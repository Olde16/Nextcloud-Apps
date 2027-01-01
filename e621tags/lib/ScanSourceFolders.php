<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\TimedJob;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use Psr\Log\LoggerInterface;

class ScanSourceFolders extends TimedJob
{
    private const INTERVAL = 299;
    private const MARKER_BATCH_SIZE = 100;

    /** @var array<int, true> */
    private array $checkedInvalidFiles = [];

    private LoggerInterface $logger;
    private IRootFolder $rootFolder;
    private IUserManager $userManager;
    private IJobList $jobList;
    private FilenameParser $filenameParser;
    private FileTagService $fileTagService;
    private FileIssueService $fileIssues;
    private Queue $queue;
    private Config $config;

    public function __construct()
    {
        $time = Server::get(ITimeFactory::class);

        parent::__construct($time);

        $this->setInterval(self::INTERVAL);
        $this->setAllowParallelRuns(false);
        $this->setTimeSensitivity(TimedJob::TIME_SENSITIVE);

        $this->logger = Server::get(LoggerInterface::class);
        $this->rootFolder = Server::get(IRootFolder::class);
        $this->userManager = Server::get(IUserManager::class);
        $this->jobList = Server::get(IJobList::class);
        $this->filenameParser = Server::get(FilenameParser::class);
        $this->fileTagService = Server::get(FileTagService::class);
        $this->fileIssues = Server::get(FileIssueService::class);
        $this->queue = Server::get(Queue::class);
        $this->config = Server::get(Config::class);
    }

    protected function run($arguments): void
    {
        $this->checkedInvalidFiles = [];
        $queued = 0;
        $batchSize = $this->config->getBatchSize();

        $this->logger->info(
            'e621Tags: bulk scan started, batch size ' .
            $batchSize
        );

        $this->userManager->callForAllUsers(
            function (IUser $user) use (
                &$queued,
                $batchSize,
            ): bool {
                if ($queued >= $batchSize) {
                    return false;
                }

                $userFolder = $this->rootFolder->getUserFolder(
                    $user->getUID()
                );

                if ($this->config->isE621Enabled()) {
                    $queued += $this->scanFolder(
                        $userFolder,
                        SourcePaths::E621,
                        false,
                        $queued,
                        $batchSize,
                    );
                }

                if ($queued >= $batchSize) {
                    return false;
                }

                if ($this->config->isE6aiEnabled()) {
                    $queued += $this->scanFolder(
                        $userFolder,
                        SourcePaths::E6AI,
                        true,
                        $queued,
                        $batchSize,
                    );
                }

                return $queued < $batchSize;
            }
        );

        $this->logger->info(
            'e621Tags: bulk scan finished, queued ' .
            $queued .
            ' files'
        );
    }

    private function scanFolder(
        Folder $userFolder,
        string $path,
        bool $isE6ai,
        int $alreadyQueued,
        int $batchSize,
    ): int {
        if ($alreadyQueued >= $batchSize) {
            return 0;
        }

        try {
            $folder = $userFolder->get($path);

            if (!$folder instanceof Folder) {
                return 0;
            }

            return $this->scanDirectory(
                $folder,
                $isE6ai,
                $alreadyQueued,
                $batchSize,
            );
        } catch (NotFoundException) {
            // Not every user has these shared source folders mounted.
            return 0;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'e621Tags: bulk scan could not scan "' .
                $path .
                '": ' .
                $e->getMessage()
            );

            return 0;
        }
    }

    private function scanDirectory(
        Folder $folder,
        bool $isE6ai,
        int $alreadyQueued,
        int $batchSize,
    ): int {
        if ($alreadyQueued >= $batchSize) {
            return 0;
        }

        $queued = 0;

        foreach (array_chunk($folder->getDirectoryListing(), self::MARKER_BATCH_SIZE) as $nodes) {
            if ($alreadyQueued + $queued >= $batchSize) {
                break;
            }

            $candidates = [];
            $invalidFiles = [];

            foreach ($nodes as $index => $node) {
                if (!$node instanceof File) {
                    continue;
                }

                $fileId = $node->getId();

                if ($this->filenameParser->extractPostId($node->getName()) !== null) {
                    $candidates[$index] = $fileId;
                } elseif (!isset($this->checkedInvalidFiles[$fileId])) {
                    // Shared folders may be visible through multiple user mounts.
                    $this->checkedInvalidFiles[$fileId] = true;
                    $invalidFiles[$fileId] = $node;
                }
            }

            $this->warnUnprocessedFiles($invalidFiles);

            // Most files are already tagged. Check their markers in one query.
            $allProcessed = $this->fileTagService->haveAllProcessed(array_values($candidates));

            foreach ($nodes as $index => $node) {
                if ($alreadyQueued + $queued >= $batchSize) {
                    return $queued;
                }

                if ($node instanceof Folder) {
                    $queued += $this->scanDirectory(
                        $node,
                        $isE6ai,
                        $alreadyQueued + $queued,
                        $batchSize,
                    );
                } elseif (!$allProcessed && isset($candidates[$index]) && $node instanceof File) {
                    if ($this->queueFile($node, $isE6ai)) {
                        $queued++;
                    }
                }
            }
        }

        return $queued;
    }

    /** @param array<int, File> $files */
    private function warnUnprocessedFiles(array $files): void
    {
        if ($this->fileTagService->haveAllProcessed(array_keys($files))) {
            return;
        }

        foreach ($files as $fileId => $file) {
            if (!$this->fileTagService->hasProcessed($fileId)) {
                $this->fileIssues->reportInvalidFilename($file);
            }
        }
    }

    private function queueFile(
        File $file,
        bool $isE6ai,
    ): bool {
        if ($isE6ai) {
            if (!$this->config->isE6aiEnabled()) {
                return false;
            }
        } else {
            if (!$this->config->isE621Enabled()) {
                return false;
            }
        }

        $fileId = $file->getId();

        if ($this->fileTagService->hasProcessed($fileId)) {
            return false;
        }

        $jobClass = $isE6ai
            ? TagFromFloofgens::class
            : TagFromE621::class;

        if ($this->jobList->has(
            $jobClass,
            ['fileId' => $fileId]
        )) {
            return false;
        }

        if ($isE6ai) {
            $this->queue->addE6ai($fileId);

            $this->logger->info(
                'e621Tags: bulk scan queued Floofgens file ' .
                $fileId .
                ' (' .
                $file->getName() .
                ')'
            );
        } else {
            $this->queue->addE621($fileId);

            $this->logger->info(
                'e621Tags: bulk scan queued e621 file ' .
                $fileId .
                ' (' .
                $file->getName() .
                ')'
            );
        }

        return true;
    }
}
