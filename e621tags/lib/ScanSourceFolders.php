<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\AppFramework\Utility\ITimeFactory;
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
    private const MAX_SEEN_FILES = 50000;

    /** @var array<string, true> */
    private array $seenFiles = [];

    private LoggerInterface $logger;
    private IRootFolder $rootFolder;
    private IUserManager $userManager;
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
        $this->filenameParser = Server::get(FilenameParser::class);
        $this->fileTagService = Server::get(FileTagService::class);
        $this->fileIssues = Server::get(FileIssueService::class);
        $this->queue = Server::get(Queue::class);
        $this->config = Server::get(Config::class);
    }

    protected function run($arguments): void
    {
        $this->seenFiles = [];
        $queued = 0;

        if (!$this->config->isE621Enabled() && !$this->config->isE6aiEnabled()) {
            return;
        }

        $batchSize = $this->config->getBatchSize();

        $this->logger->info(
            'e621Tags: bulk scan started, batch size ' .
            $batchSize
        );

        $sources = [
            'e621' => SourcePaths::E621,
            'e6ai' => SourcePaths::E6AI,
        ];

        $this->userManager->callForAllUsers(function (IUser $user) use (&$queued, $batchSize, $sources): bool {
            if ($queued >= $batchSize) {
                return false;
            }

            try {
                $userFolder = $this->rootFolder->getUserFolder($user->getUID());

                foreach ($sources as $source => $path) {
                    if ($queued >= $batchSize) {
                        break;
                    }

                    if ($this->config->isSourceEnabled($source)) {
                        $this->scanFolder($userFolder, $path, $source, $queued, $batchSize);
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->warning('e621Tags: could not scan user folder: ' . $e->getMessage());
            }

            return $queued < $batchSize;
        });

        $this->logger->info(
            'e621Tags: bulk scan finished, queued ' .
            $queued .
            ' files'
        );
    }

    private function scanFolder(
        Folder $userFolder,
        string $path,
        string $source,
        int &$queued,
        int $batchSize,
    ): void {
        try {
            $folder = $userFolder->get($path);

            if ($folder instanceof Folder) {
                $this->scanDirectory($folder, $source, $queued, $batchSize);
            }
        } catch (NotFoundException) {
            // Not every user has these shared source folders mounted.
        } catch (\Throwable $e) {
            $this->logger->warning('e621Tags: bulk scan could not scan "' . $path . '": ' . $e->getMessage());
        }
    }

    private function scanDirectory(
        Folder $folder,
        string $source,
        int &$queued,
        int $batchSize,
    ): void {
        if ($queued >= $batchSize) {
            return;
        }

        foreach (array_chunk($folder->getDirectoryListing(), self::MARKER_BATCH_SIZE) as $nodes) {
            if ($queued >= $batchSize) {
                break;
            }

            $candidates = [];

            foreach ($nodes as $index => $node) {
                if (!$node instanceof File) {
                    continue;
                }

                $fileId = $node->getId();
                // Do not skip entire mounts: different users may see different
                // children. Deduplicate only files already visible in this run.
                $key = $source . ':' . $fileId;

                if (isset($this->seenFiles[$key])) {
                    continue;
                }

                // Bound memory use for especially large libraries.
                if (count($this->seenFiles) < self::MAX_SEEN_FILES) {
                    $this->seenFiles[$key] = true;
                }

                if ($this->filenameParser->extractPostId($node->getName()) !== null) {
                    $candidates[$index] = $fileId;
                } else {
                    $this->fileIssues->reportInvalidFilename($node);
                }
            }

            // Most files are already tagged. Check their markers in one query.
            $unprocessed = array_fill_keys(
                $this->fileTagService->getUnprocessedFileIds(array_values($candidates)),
                true,
            );

            foreach ($nodes as $index => $node) {
                if ($queued >= $batchSize) {
                    return;
                }

                if ($node instanceof Folder) {
                    $this->scanDirectory($node, $source, $queued, $batchSize);
                } elseif (isset($candidates[$index], $unprocessed[$candidates[$index]])) {
                    if ($this->queue->addSourceFile($source, $candidates[$index])) {
                        $queued++;
                    }
                }
            }
        }
    }
}
