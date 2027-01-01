<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCA\E621Tags\Db\ApiDataService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

abstract class PostTagJob extends QueuedJob
{
    public function __construct(
        ITimeFactory $time,
        private LoggerInterface $logger,
        private SourceFiles $sourceFiles,
        private FileTagService $fileTagService,
        private FileIssueService $fileIssues,
        private PostLookupService $postLookup,
        private ApiDataService $apiDataService,
        private TagSelection $tagSelection,
    ) {
        parent::__construct($time);
        $this->setAllowParallelRuns(false);
    }

    abstract protected function getSource(): string;

    protected function run($arguments): void
    {
        $fileId = (int)($arguments['fileId'] ?? 0);
        $source = $this->getSource();

        if ($fileId <= 0 || !$this->tagSelection->isSourceEnabled($source)) {
            return;
        }

        try {
            // A file may have moved since the listener or scanner queued it.
            $file = $this->sourceFiles->find($fileId, $source);

            if ($file === null || $this->fileTagService->hasProcessed($fileId)) {
                return;
            }

            $postId = $this->fileIssues->getPostIdOrReport($file);

            if ($postId === null) {
                return;
            }

            $storedPost = $this->apiDataService->findPostBySourceAndPostId($source, $postId);

            if ($storedPost !== null) {
                $recordId = (int)$storedPost['id'];
                $this->apiDataService->linkFile($recordId, $fileId);
                $rating = $storedPost['rating'] ?? null;
            } else {
                $post = $this->postLookup->getPost($source, $postId);

                // Do not link or tag a file that changed during an API request.
                if ($this->sourceFiles->find($fileId, $source, $postId) === null) {
                    return;
                }

                $recordId = $this->apiDataService->savePost($source, $fileId, $postId, $post);
                $rating = $post['rating'] ?? null;
            }

            $tags = $this->tagSelection->select(
                $source,
                $this->apiDataService->getTags($recordId),
                is_string($rating) ? $rating : null,
            );

            $this->fileTagService->addTags($fileId, $tags);
            $this->fileTagService->markProcessed($fileId);
            $this->fileIssues->resolveFile($fileId);

            $this->logger->info(
                'e621Tags: processed file ' . $fileId . ' from ' . $source . ' post ' . $postId
            );
        } catch (PostNotFoundException $e) {
            $this->fileIssues->reportMissingPost($source, $postId, [$fileId]);
        } catch (\Throwable $e) {
            $this->logger->error(
                'e621Tags: failed to process file ' . $fileId . ': ' . $e->getMessage(),
                ['exception' => $e]
            );

            throw $e;
        }
    }
}
