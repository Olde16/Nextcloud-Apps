<?php

declare(strict_types=1);

namespace OCP {
    interface IConfig {
        public function getAppValue(string $app, string $key, string $default): string;
    }
}
namespace OCP\AppFramework\Utility {
    interface ITimeFactory {}
}
namespace OCP\BackgroundJob {
    class TimedJob {
        public const TIME_INSENSITIVE = 0;
        public function __construct(\OCP\AppFramework\Utility\ITimeFactory $time) {}
        protected function setInterval(int $interval): void {}
        protected function setAllowParallelRuns(bool $allow): void {}
        protected function setTimeSensitivity(int $sensitivity): void {}
    }
}
namespace Psr\Log {
    interface LoggerInterface {
        public function info(string $message): void;
        public function warning(string $message): void;
    }
}
namespace OCA\E621Tags\Db {
    class ApiDataService {
        public array $refreshed = [];
        public array $checked = [];

        public function getPostsForUpdate(array $sources, int $limit, ?\DateTimeImmutable $checkedBefore = null): array {
            if ($checkedBefore === null || abs(time() - $checkedBefore->getTimestamp() - 3600) > 5) {
                throw new \RuntimeException('Expected an hourly minimum check interval.');
            }
            return [
                ['id' => 1, 'source' => 'e621', 'post_id' => 123, 'change_seq' => 1, 'rating' => 's'],
                ['id' => 2, 'source' => 'e621', 'post_id' => 456, 'change_seq' => 1, 'rating' => 'q'],
                ['id' => 3, 'source' => 'e621', 'post_id' => 789, 'change_seq' => 1, 'rating' => 's'],
            ];
        }

        public function getTags(int $recordId): array {
            return $this->refreshed === []
                ? ['general' => ['old_tag', 'same_tag']]
                : ['general' => ['new_tag', 'same_tag']];
        }

        public function refreshPost(string $source, int $postId, array $post): void {
            $this->refreshed[] = $postId;
        }

        public function getLinkedFileIds(int $recordId): array {
            return [100, 101];
        }

        public function markChecked(int $recordId): void {
            $this->checked[] = $recordId;
        }
    }
}
namespace OCA\E621Tags {
    class E621Service {
        public function getPost(int $id): array {
            if ($id === 789) {
                throw new PostNotFoundException('HTTP 404');
            }
            if ($id === 456) {
                throw new \RuntimeException('Temporary test failure');
            }
            return ['id' => $id, 'change_seq' => 2, 'rating' => 's', 'tags' => ['general' => ['new_tag', 'same_tag']]];
        }
    }

    class E6aiService {}

    class FileIssueService {
        public array $missing = [];
        public array $resolved = [];
        public function reportMissingPost(string $source, int $postId, array $fileIds): void {
            $this->missing[] = [$source, $postId, $fileIds];
        }
        public function resolvePosts(array $posts): void {
            $this->resolved = $posts;
        }
    }

    class Queue {
        public array $jobs = [];

        public function addFileTagUpdate(int $recordId, int $fileId, array $obsoleteTags = []): void {
            $this->jobs[] = [$recordId, $fileId, $obsoleteTags];
        }
    }
}
namespace {
    require_once __DIR__ . '/../lib/Config.php';
    require_once __DIR__ . '/../lib/TagSelection.php';
    require_once __DIR__ . '/../lib/PostLookupService.php';
    require_once __DIR__ . '/../lib/StoredPostUpdater.php';
    require_once __DIR__ . '/../lib/RefreshStoredPosts.php';
    require_once __DIR__ . '/../lib/PostNotFoundException.php';

    use OCA\E621Tags\RefreshStoredPosts;
    use OCA\E621Tags\StoredPostUpdater;
    use OCA\E621Tags\Config;
    use OCA\E621Tags\Db\ApiDataService;
    use OCA\E621Tags\E621Service;
    use OCA\E621Tags\E6aiService;
    use OCA\E621Tags\Queue;
    use OCA\E621Tags\PostLookupService;
    use OCA\E621Tags\TagSelection;
    use OCA\E621Tags\FileIssueService;

    $config = new Config(new class implements \OCP\IConfig {
        public function getAppValue(string $app, string $key, string $default): string {
            return $default;
        }
    });

    $database = new ApiDataService();
    $queue = new Queue();
    $fileIssues = new FileIssueService();

    $updater = new StoredPostUpdater($database, $queue, new TagSelection($config));
    $job = new class(
        new class implements \OCP\AppFramework\Utility\ITimeFactory {},
        new class implements \Psr\Log\LoggerInterface {
            public function info(string $message): void {}
            public function warning(string $message): void {}
        },
        $database,
        new PostLookupService(new E621Service(), new E6aiService()),
        $config,
        $updater,
        $fileIssues,
    ) extends RefreshStoredPosts {
        public function execute(): void {
            $this->run([]);
        }
    };

    $job->execute();

    if ($database->refreshed !== [123] || $queue->jobs !== [
        [1, 100, ['old_tag']],
        [1, 101, ['old_tag']],
    ]) {
        throw new RuntimeException('Each linked file must receive an update with only obsolete tags.');
    }

    echo "[PASS] Changed post refreshes all linked files\n";

    if ($database->checked !== [2, 3]) {
        throw new RuntimeException('A failed post must rotate without overwriting its metadata.');
    }

    echo "[PASS] Failed checks rotate through the schedule\n";

    if ($fileIssues->missing !== [['e621', 789, [100, 101]]] || $fileIssues->resolved !== ['e621' => [123]]) {
        throw new RuntimeException('HTTP 404 must report linked files; successful checks resolve errors.');
    }

    echo "[PASS] Only confirmed HTTP 404 reports missing stored posts\n";

    $hasChanged = new ReflectionMethod(StoredPostUpdater::class, 'hasChanged');

    if (!$hasChanged->invoke($updater,
        ['change_seq' => 42, 'updated_at' => '2026-11-01T00:00:00Z'],
        ['change_seq' => 42, 'updated_at' => '2026-12-01T00:00:00Z'],
    )) {
        throw new RuntimeException('An identical sequence must not hide a changed provider timestamp.');
    }

    if ($hasChanged->invoke($updater, ['change_seq' => 42], ['change_seq' => 42])) {
        throw new RuntimeException('Matching sequences are sufficient when timestamps are unavailable.');
    }

    echo "[PASS] Provider migration timestamp comparison\n";
    echo "API update job test: OK\n";
}
