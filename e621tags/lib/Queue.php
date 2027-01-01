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

    /** Return true only if a new source job was queued. */
    public function addSourceFile(string $source, int $fileId): bool
    {
        return $this->addSourceJob($source, ['fileId' => $fileId]);
    }

    public function addRecheck(string $source, int $fileId, int $postId, string $revision): bool
    {
        if ($postId <= 0 || !preg_match('/^[a-f0-9]{64}$/D', $revision)) {
            return false;
        }

        return $this->addSourceJob($source, [
            'fileId' => $fileId,
            'postId' => $postId,
            'recheckRevision' => $revision,
        ]);
    }

    private function addSourceJob(string $source, array $arguments): bool
    {
        $fileId = $arguments['fileId'];

        if ($fileId <= 0 || !$this->config->isSourceEnabled($source)) {
            return false;
        }

        $jobClass = match ($source) {
            'e621' => TagFromE621::class,
            'e6ai' => TagFromFloofgens::class,
        };

        if ($this->jobList->has($jobClass, $arguments)) {
            return false;
        }

        $this->jobList->add($jobClass, $arguments);
        $this->logger->info('e621Tags: queued ' . $source . ' file ' . $fileId);

        return true;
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
