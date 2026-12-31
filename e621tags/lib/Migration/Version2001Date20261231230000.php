<?php

declare(strict_types=1);

namespace OCA\E621Tags\Migration;

use Closure;
use OCA\E621Tags\ApiDataUpdateJob;
use OCA\E621Tags\BulkScanJob;
use OCA\E621Tags\E621TagJob;
use OCA\E621Tags\E6aiTagJob;
use OCA\E621Tags\FileTagUpdateJob;
use OCA\E621Tags\RefreshFileTags;
use OCA\E621Tags\RefreshStoredPosts;
use OCA\E621Tags\ScanSourceFolders;
use OCA\E621Tags\TagFromE621;
use OCA\E621Tags\TagFromFloofgens;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version2001Date20261231230000 extends SimpleMigrationStep
{
    private const BATCH_SIZE = 100;

    public function __construct(private IJobList $jobList)
    {
    }

    public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void
    {
        $renamedJobs = [
            BulkScanJob::class => ScanSourceFolders::class,
            ApiDataUpdateJob::class => RefreshStoredPosts::class,
            E621TagJob::class => TagFromE621::class,
            E6aiTagJob::class => TagFromFloofgens::class,
            FileTagUpdateJob::class => RefreshFileTags::class,
        ];

        foreach ($renamedJobs as $oldClass => $newClass) {
            $this->renameJobs($oldClass, $newClass);
        }
    }

    private function renameJobs(string $oldClass, string $newClass): void
    {
        do {
            $jobs = [];

            // Read a bounded batch before modifying the job list.
            foreach ($this->jobList->getJobsIterator($oldClass, self::BATCH_SIZE, 0) as $job) {
                $jobs[$job->getId()] = $job->getArgument();
            }

            foreach ($jobs as $id => $argument) {
                if (!$this->jobList->has($newClass, $argument)) {
                    $this->jobList->add($newClass, $argument);
                }

                // Only remove the old job once its replacement exists.
                $this->jobList->removeById((string)$id);
            }
        } while ($jobs !== []);
    }
}
