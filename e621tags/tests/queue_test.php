<?php

declare(strict_types=1);

namespace OCP {
    interface IConfig
    {
    }
}

namespace OCP\BackgroundJob {
    interface IJobList
    {
        public function add(string $jobClass, array $arguments = []): void;
        public function has(string $jobClass, array $arguments): bool;
    }
}

namespace Psr\Log {
    interface LoggerInterface
    {
        public function info(string $message): void;
        public function debug(string $message): void;
    }
}

namespace OCA\E621Tags\Tests {
    require_once __DIR__ . '/../lib/Config.php';
    require_once __DIR__ . '/../lib/Queue.php';

    class TestConfig extends \OCA\E621Tags\Config
    {
        public bool $e621Enabled = true;
        public bool $e6aiEnabled = true;

        public function __construct()
        {
        }

        public function isE621Enabled(): bool
        {
            return $this->e621Enabled;
        }

        public function isE6aiEnabled(): bool
        {
            return $this->e6aiEnabled;
        }
    }

    class TestLogger implements \Psr\Log\LoggerInterface
    {
        public function info(string $message): void
        {
        }

        public function debug(string $message): void
        {
        }
    }

    class FakeJobList implements \OCP\BackgroundJob\IJobList
    {
        /** @var list<array{jobClass: string, arguments: array<string, int>}> */
        public array $jobs = [];

        public function has(string $jobClass, array $arguments): bool
        {
            return in_array(['jobClass' => $jobClass, 'arguments' => $arguments], $this->jobs, true);
        }

        public function add(string $jobClass, array $arguments = []): void
        {
            $this->jobs[] = [
                'jobClass' => $jobClass,
                'arguments' => $arguments,
            ];
        }
    }
}

namespace {
    use OCA\E621Tags\TagFromFloofgens;
    use OCA\E621Tags\TagFromE621;
    use OCA\E621Tags\RefreshFileTags;
    use OCA\E621Tags\Queue;
    use OCA\E621Tags\Tests\FakeJobList;
    use OCA\E621Tags\Tests\TestConfig;
    use OCA\E621Tags\Tests\TestLogger;

    $jobs = new FakeJobList();
    $config = new TestConfig();
    $queue = new Queue($jobs, $config, new TestLogger());

    $queue->addSourceFile('e621', 101);

    if (
        count($jobs->jobs) !== 1 ||
        $jobs->jobs[0]['jobClass'] !== TagFromE621::class ||
        $jobs->jobs[0]['arguments'] !== ['fileId' => 101]
    ) {
        echo "[FAIL] Enabled e621 source should queue TagFromE621\n";
        exit(1);
    }

    echo "[PASS] Enabled e621 queueing\n";
    if ($queue->addSourceFile('e621', 101) || $queue->addSourceFile('unknown', 101) ||
        $queue->addSourceFile('e621', 0) || count($jobs->jobs) !== 1) {
        throw new RuntimeException('Duplicate, unknown or invalid source jobs must not increase the queue.');
    }
    echo "[PASS] Duplicate, unknown and invalid source jobs are rejected\n";

    $config->e621Enabled = false;
    $queue->addSourceFile('e621', 102);

    if (count($jobs->jobs) !== 1) {
        echo "[FAIL] Disabled e621 source should not queue a job\n";
        exit(1);
    }

    echo "[PASS] Disabled e621 queueing\n";

    $config->e6aiEnabled = true;
    $queue->addSourceFile('e6ai', 201);

    if (
        count($jobs->jobs) !== 2 ||
        $jobs->jobs[1]['jobClass'] !== TagFromFloofgens::class ||
        $jobs->jobs[1]['arguments'] !== ['fileId' => 201]
    ) {
        echo "[FAIL] Enabled e6AI source should queue TagFromFloofgens\n";
        exit(1);
    }

    echo "[PASS] Enabled e6AI queueing\n";

    $config->e6aiEnabled = false;
    $queue->addSourceFile('e6ai', 202);

    if (count($jobs->jobs) !== 2) {
        echo "[FAIL] Disabled e6AI source should not queue a job\n";
        exit(1);
    }

    echo "[PASS] Disabled e6AI queueing\n";

    $queue->addFileTagUpdate(303, 403, ['old_tag']);

    if (
        count($jobs->jobs) !== 3 ||
        $jobs->jobs[2]['jobClass'] !== RefreshFileTags::class ||
        $jobs->jobs[2]['arguments'] !== [
            'postRecordId' => 303,
            'fileId' => 403,
            'obsoleteTags' => ['old_tag'],
        ]
    ) {
        echo "[FAIL] Valid file tag update should be queued\n";
        exit(1);
    }

    echo "[PASS] File tag update queueing\n";

    $queue->addFileTagUpdate(0, 404);
    $queue->addFileTagUpdate(304, 0);
    $queue->addFileTagUpdate(-1, 405);
    $queue->addFileTagUpdate(305, -1);

    if (count($jobs->jobs) !== 3) {
        echo "[FAIL] Invalid file tag update arguments should not queue jobs\n";
        exit(1);
    }

    echo "[PASS] Invalid file tag update arguments\n";
    $config->e621Enabled = true;
    $revision = str_repeat('a', 64);
    if (!$queue->addRecheck('e621', 101, 123, $revision) ||
        $queue->addRecheck('e621', 101, 123, $revision) ||
        $jobs->jobs[3]['arguments'] !== ['fileId' => 101, 'postId' => 123, 'recheckRevision' => $revision]) {
        throw new RuntimeException('Manual rechecks must preserve the selection and deduplicate jobs.');
    }

    echo "[PASS] Manual rechecks use the existing source job with a revision\n";
    echo "Queue test: OK\n";
}
