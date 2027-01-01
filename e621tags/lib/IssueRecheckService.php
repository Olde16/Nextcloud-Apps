<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCA\E621Tags\Db\FileIssueRepository;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class IssueRecheckService
{
    public function __construct(
        private FileIssueRepository $repository,
        private FileIssueService $fileIssues,
        private IRootFolder $rootFolder,
        private IUserSession $userSession,
        private FilenameParser $parser,
        private Config $config,
        private Queue $queue,
        private LoggerInterface $logger,
    ) {
    }

    /** Verify the selection and only queue a check through the admin's own mount. */
    public function recheck(int $fileId, string $revision): string
    {
        try {
            $issue = $this->repository->find($fileId);

            if ($issue === null) {
                return 'gone';
            }

            if (!hash_equals(FileIssueRepository::revision($issue), $revision)) {
                return 'changed';
            }

            $user = $this->userSession->getUser();

            if ($user === null) {
                return 'not_accessible_or_changed';
            }

            $folder = $this->rootFolder->getUserFolder($user->getUID());

            foreach ($folder->getById($fileId) as $file) {
                if (!$file instanceof File || $file->getId() !== $fileId ||
                    !$file->isReadable() || SourcePaths::getSource($file->getPath()) !== $issue['source']) {
                    continue;
                }

                // Rechecking intentionally permits a corrected filename.
                $source = (string)$issue['source'];

                if (!$this->config->isSourceEnabled($source)) {
                    return 'source_disabled';
                }

                $postId = $this->parser->extractPostId($file->getName());

                if ($postId === null) {
                    $this->fileIssues->reportInvalidFilename($file);
                    return 'invalid_filename';
                }

                return $this->queue->addRecheck($source, $fileId, $postId, $revision)
                    ? 'queued'
                    : 'already_queued';
            }

            return 'not_accessible_or_changed';
        } catch (\Throwable $e) {
            $this->logger->error('e621Tags: could not queue recheck for file ' . $fileId, [
                'app' => 'e621tags',
                'exception' => $e,
            ]);

            return 'recheck_failed';
        }
    }
}
