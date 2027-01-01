<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCA\E621Tags\Db\FileIssueRepository;
use OCP\Files\File;
use Psr\Log\LoggerInterface;

class FileIssueService
{
    public function __construct(
        private FileIssueRepository $repository,
        private FilenameParser $parser,
        private SourceFiles $sourceFiles,
        private LoggerInterface $logger,
    ) {
    }

    public function getPostIdOrReport(File $file): ?int
    {
        $postId = $this->parser->extractPostId($file->getName());

        if ($postId === null) {
            $this->reportInvalidFilename($file);
        }

        return $postId;
    }

    public function reportInvalidFilename(File $file): void
    {
        $this->report($file, FileIssueRepository::INVALID_FILENAME, null);
    }

    /** @param list<int> $fileIds */
    public function reportMissingPost(string $source, int $postId, array $fileIds): void
    {
        foreach ($fileIds as $fileId) {
            $file = $this->sourceFiles->find($fileId, $source, $postId);

            if ($file !== null) {
                $this->report($file, FileIssueRepository::NOT_FOUND, $postId);
            }
        }
    }

    public function matchesRevision(int $fileId, string $revision): bool
    {
        $issue = $this->repository->find($fileId);

        return $issue !== null && hash_equals(FileIssueRepository::revision($issue), $revision);
    }

    public function resolveFile(int $fileId): void
    {
        $this->repository->remove($fileId);
    }

    /** @param array<string, list<int>> $postsBySource */
    public function resolvePosts(array $postsBySource): void
    {
        foreach ($postsBySource as $source => $postIds) {
            $this->repository->clearPostFailures($source, $postIds);
        }
    }

    private function report(File $file, string $reason, ?int $postId): void
    {
        $path = $file->getPath();
        $source = SourcePaths::getSource($path);

        // Files outside the configured source folders remain invisible.
        if ($source === null ||
            !$this->repository->record($file->getId(), $source, $reason, $postId, $path)) {
            return;
        }

        $description = $reason === FileIssueRepository::INVALID_FILENAME
            ? 'without a valid post ID'
            : 'with HTTP 404 for post ' . $postId;

        $this->logger->info(
            'e621Tags: ignored file ' . $file->getId() . ' ' . $description . ': "' . $path . '"',
            ['app' => 'e621tags'],
        );
    }
}
