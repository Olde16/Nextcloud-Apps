<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;

class Queue
{
    public function __construct(
        private IJobList $jobList,
        private Config $config,
        private LoggerInterface $logger,
    ) {
    }

    public function addE621(int $fileId): void
    {
        $this->addPostJob($fileId, TagFromE621::class, $this->config->isE621Enabled());
    }

    public function addE6ai(int $fileId): void
    {
        $this->addPostJob($fileId, TagFromFloofgens::class, $this->config->isE6aiEnabled());
    }

    private function addPostJob(int $fileId, string $jobClass, bool $enabled): void
    {
        if (!$enabled || $fileId <= 0) {
            return;
        }

        $this->jobList->add($jobClass, ['fileId' => $fileId]);

        $this->logger->info('e621Tags: queued ' . $jobClass . ' for file ' . $fileId);
    }

    public function addFileTagUpdate(
        int $postRecordId,
        int $fileId,
        array $obsoleteTags = [],
    ): void {
        if ($postRecordId <= 0 || $fileId <= 0) {
            $this->logger->debug(
                'e621Tags: skipped file tag update job because of invalid arguments'
            );

            return;
        }

        $this->jobList->add(
            RefreshFileTags::class,
            [
                'postRecordId' => $postRecordId,
                'fileId' => $fileId,
                'obsoleteTags' => $obsoleteTags,
            ]
        );

        $this->logger->info(
            'e621Tags: queued file tag update for post record ' .
            $postRecordId .
            ' and file ' .
            $fileId
        );
    }
}
