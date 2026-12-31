<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCA\E621Tags\Db\ApiDataService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

class FileTagUpdateJob extends QueuedJob
{
    public function __construct(
        ITimeFactory $time,
        private LoggerInterface $logger,
        private IRootFolder $rootFolder,
        private FileTagService $fileTagService,
        private ApiDataService $apiDataService,
        private TagSelection $tagSelection,
    ) {
        parent::__construct($time);

        $this->setAllowParallelRuns(false);
    }

    protected function run($arguments): void
    {
        $postRecordId = (int)(
            $arguments['postRecordId'] ?? 0
        );

        $fileId = (int)(
            $arguments['fileId'] ?? 0
        );

        if ($postRecordId <= 0 || $fileId <= 0) {
            $this->logger->warning(
                'e621Tags: invalid arguments for file tag update'
            );

            return;
        }

        try {
            $post = $this->apiDataService->findPostByRecordId(
                $postRecordId
            );

            if ($post === null) {
                $this->logger->warning(
                    'e621Tags: stored post record ' .
                    $postRecordId .
                    ' could not be found'
                );

                return;
            }

            $source = (string)($post['source'] ?? '');

            if (!$this->tagSelection->isSourceEnabled($source)) {
                $this->logger->info(
                    'e621Tags: file tag update skipped for disabled source ' .
                    $source
                );

                return;
            }

            $postId = (int)($post['post_id'] ?? 0);

            $file = $this->findFile($fileId);

            if ($file === null) {
                $this->logger->warning(
                    'e621Tags: file ' .
                    $fileId .
                    ' no longer exists for ' .
                    $source .
                    ' post ' .
                    $postId
                );

                return;
            }

            $tagGroups = $this->apiDataService->getTags(
                $postRecordId
            );

            $rating = isset($post['rating'])
                ? (string)$post['rating']
                : null;

            $desiredTags = $this->tagSelection->select(
                $source,
                $tagGroups,
                $rating,
            );

            // Older queued jobs lack obsoleteTags; in that case, add tags
            // without deleting any existing tag assignments.
            $obsoleteTags = $arguments['obsoleteTags'] ?? [];

            $this->fileTagService->replaceTags(
                $fileId,
                $desiredTags,
                is_array($obsoleteTags) ? $obsoleteTags : [],
            );

            $this->logger->info(
                'e621Tags: updated file tags for file ' .
                $fileId .
                ' from ' .
                $source .
                ' post ' .
                $postId
            );
        } catch (\Throwable $e) {
            $this->logger->error(
                'e621Tags: failed to update file tags for file ' .
                $fileId .
                ' and post record ' .
                $postRecordId .
                ': ' .
                $e->getMessage(),
                [
                    'exception' => $e,
                ]
            );

            throw $e;
        }
    }

    private function findFile(
        int $fileId,
    ): ?File {
        $files = $this->rootFolder->getById($fileId);

        foreach ($files as $file) {
            if ($file instanceof File) {
                return $file;
            }
        }

        return null;
    }
}
