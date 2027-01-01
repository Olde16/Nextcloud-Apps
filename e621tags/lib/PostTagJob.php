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
        private StoredPostUpdater $postUpdater,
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

        $revision = $arguments['recheckRevision'] ?? null;
        $recheck = is_string($revision);
        $expectedPostId = $recheck ? (int)($arguments['postId'] ?? 0) : null;

        try {
            if ($recheck && ($expectedPostId <= 0 || !$this->fileIssues->matchesRevision($fileId, $revision))) {
                return;
            }

            // A file may have moved since the listener or scanner queued it.
            $file = $this->sourceFiles->find($fileId, $source, $expectedPostId);

            if ($file === null || (!$recheck && $this->fileTagService->hasProcessed($fileId))) {
                return;
            }

            $postId = $this->fileIssues->getPostIdOrReport($file);

            if ($postId === null) {
                return;
            }

            $storedPost = $this->apiDataService->findPostBySourceAndPostId($source, $postId);
            $obsoleteTags = [];

            // A manual recheck must verify a post with the real provider, even
            // if metadata already exists in the app's cache.
            if ($storedPost === null || $recheck) {
                $post = $this->postLookup->getPost($source, $postId);

                if ($this->sourceFiles->find($fileId, $source, $postId) === null ||
                    ($recheck && !$this->fileIssues->matchesRevision($fileId, $revision))) {
                    return;
                }
            }

            if ($storedPost === null) {
                $recordId = $this->apiDataService->savePost($source, $fileId, $postId, $post);
                $rating = $post['rating'] ?? null;
            } else {
                $recordId = (int)$storedPost['id'];
                $rating = $storedPost['rating'] ?? null;

                if ($recheck) {
                    $changedTags = $this->postUpdater->update($storedPost, $post);
                    $obsoleteTags = $changedTags ?? [];
                    if ($changedTags !== null) {
                        $rating = $post['rating'] ?? null;
                    }
                }

                $this->apiDataService->linkFile($recordId, $fileId);
            }

            $tags = $this->tagSelection->select(
                $source,
                $this->apiDataService->getTags($recordId),
                is_string($rating) ? $rating : null,
            );

            if ($recheck) {
                // Correct only the selected file. Preserve unrelated manual tags.
                foreach ($this->apiDataService->getLinkedPostsForFile($fileId) as $linked) {
                    if ((int)$linked['id'] !== $recordId) {
                        $obsoleteTags = array_merge($obsoleteTags, $this->tagSelection->select(
                            (string)$linked['source'],
                            $this->apiDataService->getTags((int)$linked['id']),
                            is_string($linked['rating'] ?? null) ? $linked['rating'] : null,
                            false,
                        ));
                    }
                }

                $this->fileTagService->replaceTags($fileId, $tags, $obsoleteTags);
                $this->apiDataService->removeOtherFileLinks($fileId, $recordId);
            } else {
                $this->fileTagService->addTags($fileId, $tags);
                $this->fileTagService->markProcessed($fileId);
            }
            if (!$recheck || $this->fileIssues->matchesRevision($fileId, $revision)) {
                $this->fileIssues->resolveFile($fileId);
            }

            $this->logger->info(
                'e621Tags: processed file ' . $fileId . ' from ' . $source . ' post ' . $postId
            );
        } catch (PostNotFoundException $e) {
            if (!$recheck || $this->fileIssues->matchesRevision($fileId, $revision)) {
                $this->fileIssues->reportMissingPost($source, $postId, [$fileId]);
            }
        } catch (\Throwable $e) {
            $this->logger->error(
                'e621Tags: failed to process file ' . $fileId . ': ' . $e->getMessage(),
                ['exception' => $e]
            );

            throw $e;
        }
    }
}
