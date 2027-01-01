<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCA\E621Tags\Db\ApiDataService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

class RefreshStoredPosts extends TimedJob
{
    private const INTERVAL = 599;
    private const MAX_POSTS_PER_RUN = 100;
    private const RUN_BUDGET_SECONDS = 240;

    public function __construct(
        ITimeFactory $time,
        private LoggerInterface $logger,
        private ApiDataService $apiDataService,
        private E621Service $e621Service,
        private E6aiService $e6aiService,
        private Config $config,
        private Queue $queue,
        private TagSelection $tagSelection,
        private FileIssueService $fileIssues,
    ) {
        parent::__construct($time);

        $this->setInterval(self::INTERVAL);
        $this->setAllowParallelRuns(false);
        $this->setTimeSensitivity(TimedJob::TIME_INSENSITIVE);
    }

    protected function run($arguments): void
    {
        $sources = [];

        if ($this->config->isE621Enabled()) {
            $sources[] = 'e621';
        }

        if ($this->config->isE6aiEnabled()) {
            $sources[] = 'e6ai';
        }

        if ($sources === []) {
            $this->logger->info(
                'e621Tags: API data update skipped, all APIs disabled'
            );

            return;
        }

        $records = $this->apiDataService->getPostsForUpdate(
            $sources,
            self::MAX_POSTS_PER_RUN,
        );

        if ($records === []) {
            $this->logger->info(
                'e621Tags: API data update found no posts to check'
            );

            return;
        }

        $checked = 0;
        $updated = 0;
        $failed = 0;
        $reachablePosts = [];

        $this->logger->info(
            'e621Tags: API data update started, checking ' .
            count($records) .
            ' posts'
        );

        $startedAt = microtime(true);

        foreach ($records as $record) {
            if (microtime(true) - $startedAt >= self::RUN_BUDGET_SECONDS) {
                break;
            }

            $source = (string)$record['source'];
            $postId = (int)$record['post_id'];
            $recordId = (int)$record['id'];

            try {
                $post = $this->getPost(
                    $source,
                    $postId
                );

                $reachablePosts[$source][] = $postId;

                if ($this->hasChanged($record, $post)) {
                    $oldTags = $this->tagSelection->select(
                        $source,
                        $this->apiDataService->getTags($recordId),
                        is_string($record['rating'] ?? null) ? $record['rating'] : null,
                        false,
                    );

                    $this->apiDataService->refreshPost($source, $postId, $post);

                    $newTags = $this->tagSelection->select(
                        $source,
                        $this->apiDataService->getTags($recordId),
                        is_string($post['rating'] ?? null) ? $post['rating'] : null,
                    );
                    $obsoleteTags = array_values(array_diff($oldTags, $newTags));

                    foreach ($this->apiDataService->getLinkedFileIds($recordId) as $fileId) {
                        $this->queue->addFileTagUpdate($recordId, $fileId, $obsoleteTags);
                    }

                    $updated++;

                    $this->logger->info(
                        'e621Tags: updated stored ' . $source . ' post ' . $postId
                    );
                } else {
                    $this->apiDataService->markChecked(
                        $recordId
                    );

                    $checked++;

                    $this->logger->info(
                        'e621Tags: checked unchanged ' .
                        $source .
                        ' post ' .
                        $postId
                    );
                }
            } catch (PostNotFoundException $e) {
                $failed++;
                $this->fileIssues->reportMissingStoredPost($source, $postId, $this->apiDataService->getLinkedFileIds($recordId));
                $this->apiDataService->markChecked($recordId);
            } catch (\Throwable $e) {
                $failed++;

                $this->logger->warning(
                    'e621Tags: failed to update ' .
                    $source .
                    ' post ' .
                    $postId .
                    ': ' .
                    $e->getMessage()
                );

                // Rotate failed posts to the end of the schedule instead of
                // repeatedly blocking newer records. Their metadata stays intact.
                $this->apiDataService->markChecked($recordId);
            }
        }

        $this->fileIssues->resolvePosts($reachablePosts);

        $this->logger->info(
            'e621Tags: API data update finished, checked ' .
            $checked .
            ', updated ' .
            $updated .
            ', failed ' .
            $failed
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getPost(
        string $source,
        int $postId,
    ): array {
        return match ($source) {
            'e621' => $this->e621Service->getPost($postId),
            'e6ai' => $this->e6aiService->getPost($postId),
            default => throw new \RuntimeException(
                'Unsupported API source: ' . $source
            ),
        };
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $post
     */
    private function hasChanged(
        array $record,
        array $post,
    ): bool {
        $storedChangeSeq = $this->getNullableInt(
            $record['change_seq'] ?? null
        );

        $newChangeSeq = $this->getNullableInt(
            $post['change_seq'] ?? null
        );

        $hasComparableSequence = $storedChangeSeq !== null && $newChangeSeq !== null;

        if ($hasComparableSequence && $storedChangeSeq !== $newChangeSeq) {
            return true;
        }

        $storedUpdatedAt = $this->getNullableString(
            $record['updated_at'] ?? null
        );

        $newUpdatedAt = $this->getNullableString(
            $post['updated_at'] ?? null
        );

        if (
            $storedUpdatedAt !== null &&
            $newUpdatedAt !== null
        ) {
            return $storedUpdatedAt !== $newUpdatedAt;
        }

        // Across a provider migration a matching sequence alone does not
        // override a changed timestamp. If neither value is comparable, refresh.
        return !$hasComparableSequence;
    }

    private function getNullableString(
        mixed $value,
    ): ?string {
        if ($value === null) {
            return null;
        }

        if (!is_scalar($value)) {
            return null;
        }

        return (string)$value;
    }

    private function getNullableInt(
        mixed $value,
    ): ?int {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_numeric($value)) {
            return null;
        }

        return (int)$value;
    }
}
