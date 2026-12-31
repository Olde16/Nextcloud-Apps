<?php

declare(strict_types=1);

namespace OCP\Migration {
    interface IOutput {}
    class SimpleMigrationStep {}
}

namespace OCP\BackgroundJob {
    interface IJobList {}
}

namespace {
    require_once __DIR__ . '/../lib/Migration/Version2001Date20261231230000.php';

    use OCA\E621Tags\Migration\Version2001Date20261231230000;
    use OCP\BackgroundJob\IJobList;
    use OCP\Migration\IOutput;

    class TestJob
    {
        public function __construct(public string $id, public string $class, public mixed $argument) {}
        public function getId(): string { return $this->id; }
        public function getArgument(): mixed { return $this->argument; }
    }

    class TestJobList implements IJobList
    {
        public array $jobs = [];
        private int $nextId = 1;

        public function add(string $class, mixed $argument): void
        {
            if (!$this->has($class, $argument)) {
                $id = (string)$this->nextId++;
                $this->jobs[$id] = new TestJob($id, $class, $argument);
            }
        }

        public function has(string $class, mixed $argument): bool
        {
            foreach ($this->jobs as $job) {
                if ($job->class === $class && $job->argument === $argument) {
                    return true;
                }
            }

            return false;
        }

        public function getJobsIterator(string $class, int $limit, int $offset): iterable
        {
            $matches = array_filter($this->jobs, static fn(TestJob $job): bool => $job->class === $class);
            yield from array_slice($matches, $offset, $limit);
        }

        public function removeById(string $id): void
        {
            unset($this->jobs[$id]);
        }
    }

    function check(bool $condition, string $test): void
    {
        if (!$condition) {
            throw new RuntimeException('FAIL: ' . $test);
        }

        echo "[PASS] {$test}\n";
    }

    $jobs = new TestJobList();
    $prefix = 'OCA\\E621Tags\\';
    $jobs->add($prefix . 'BulkScanJob', null);
    $jobs->add($prefix . 'ApiDataUpdateJob', null);
    $jobs->add($prefix . 'ScanSourceFolders', null); // Existing replacement
    $jobs->add($prefix . 'E6aiTagJob', ['fileId' => 999]);
    $update = ['postRecordId' => 17, 'fileId' => 44, 'obsoleteTags' => ['old']];
    $jobs->add($prefix . 'FileTagUpdateJob', $update);
    $jobs->add('OCA\\OtherApp\\BulkScanJob', null);

    // More than one migration batch.
    for ($i = 1; $i <= 205; $i++) {
        $jobs->add($prefix . 'E621TagJob', ['fileId' => $i]);
    }

    $migration = new Version2001Date20261231230000($jobs);
    $output = new class implements IOutput {};
    $migration->postSchemaChange($output, static fn() => null, []);

    check(count($jobs->jobs) === 210, 'All jobs retained without duplicating existing replacement');
    check($jobs->has($prefix . 'ScanSourceFolders', null), 'Scan job renamed');
    check($jobs->has($prefix . 'RefreshStoredPosts', null), 'Refresh job renamed');
    check($jobs->has($prefix . 'TagFromFloofgens', ['fileId' => 999]), 'Floofgens arguments retained');
    check($jobs->has($prefix . 'RefreshFileTags', $update), 'File tag update arguments retained');
    check($jobs->has('OCA\\OtherApp\\BulkScanJob', null), 'Other apps are unaffected');

    for ($i = 1; $i <= 205; $i++) {
        if (!$jobs->has($prefix . 'TagFromE621', ['fileId' => $i]) ||
            $jobs->has($prefix . 'E621TagJob', ['fileId' => $i])) {
            throw new RuntimeException('Lost or duplicated pending job: ' . $i);
        }
    }

    check(true, 'All batches migrated');

    $migration->postSchemaChange($output, static fn() => null, []);
    check(count($jobs->jobs) === 210, 'Migration is safe to repeat');
}
