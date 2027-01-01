<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use DateTimeImmutable;
use DateTimeZone;
use OCA\E621Tags\Db\ApiDataService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

class RefreshStoredPosts extends TimedJob
{
    private const INTERVAL = 599;
    private const MAX_POSTS_PER_RUN = 100;
    private const RUN_BUDGET_SECONDS = 240;
    private const MIN_CHECK_INTERVAL_SECONDS = 3600;

    public function __construct(
        ITimeFactory $time,
        private LoggerInterface $logger,
        private ApiDataService $apiDataService,
        private PostLookupService $postLookup,
        private Config $config,
        private StoredPostUpdater $postUpdater,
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
            (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify('-' . self::MIN_CHECK_INTERVAL_SECONDS . ' seconds'),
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
                $post = $this->postLookup->getPost($source, $postId);

                if ($this->postUpdater->update($record, $post) !== null) {
                    $updated++;
                } else {
                    $checked++;
                }

                $reachablePosts[$source][] = $postId;
            } catch (PostNotFoundException $e) {
                $failed++;
                $this->fileIssues->reportMissingPost($source, $postId, $this->apiDataService->getLinkedFileIds($recordId));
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
}
