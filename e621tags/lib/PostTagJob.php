<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCA\E621Tags\Db\ApiDataService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

abstract class PostTagJob extends QueuedJob
{
    public function __construct(
        ITimeFactory $time,
        private LoggerInterface $logger,
        private IRootFolder $rootFolder,
        private FileTagService $fileTagService,
        private FileIssueService $fileIssues,
        private E621Service $e621Service,
        private E6aiService $e6aiService,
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
            $file = $this->findSourceFile($fileId, $source);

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
                $post = match ($source) {
                    'e621' => $this->e621Service->getPost($postId),
                    'e6ai' => $this->e6aiService->getPost($postId),
                    default => throw new \RuntimeException('Unsupported API source.'),
                };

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
            $this->fileIssues->reportNotFound($file, $postId);
        } catch (\Throwable $e) {
            $this->logger->error(
                'e621Tags: failed to process file ' . $fileId . ': ' . $e->getMessage(),
                ['exception' => $e]
            );

            throw $e;
        }
    }

    private function findSourceFile(int $fileId, string $source): ?File
    {
        foreach ($this->rootFolder->getById($fileId) as $file) {
            if ($file instanceof File && SourcePaths::getSource($file->getPath()) === $source) {
                return $file;
            }
        }

        return null;
    }
}
