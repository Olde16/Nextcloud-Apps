<?php

declare(strict_types=1);

define('OC_CONSOLE', true);
require '/var/www/nextcloud/lib/base.php';

use OCA\E621Tags\Db\FileIssueRepository;
use OCP\Server;

// Run in a dedicated Nextcloud test installation only.
$repository = Server::get(FileIssueRepository::class);
$fileId = 999999987;
$postId = 999999987;
$path = '/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB/artist3d.jpg';
$repository->remove($fileId);

try {
    if (!$repository->record($fileId, 'e621', FileIssueRepository::INVALID_FILENAME, null, $path)) {
        throw new RuntimeException('New issue was not recorded.');
    }

    $issue = $repository->find($fileId);
    $revision = FileIssueRepository::revision($issue);
    $otherMount = str_replace('/test/files/', '/other/files/', $path);

    if ($repository->record($fileId, 'e621', FileIssueRepository::INVALID_FILENAME, null, $otherMount)) {
        throw new RuntimeException('The same shared file was reported twice.');
    }

    echo "[PASS] Shared file issue deduplication\n";

    if (!$repository->record($fileId, 'e621', FileIssueRepository::NOT_FOUND, $postId, $path) ||
        FileIssueRepository::revision($repository->find($fileId)) === $revision) {
        throw new RuntimeException('Changed issue must invalidate an old selection.');
    }

    $matches = array_filter($repository->listAfter($fileId - 1), static fn(array $row): bool => (int)$row['file_id'] === $fileId);

    if (count($matches) !== 1) {
        throw new RuntimeException('Issue list should contain exactly one entry per file.');
    }

    echo "[PASS] Issue list and changed revision\n";

    $repository->clearPostFailures('e621', [$postId]);

    if ($repository->find($fileId) !== null) {
        throw new RuntimeException('Successful API response did not resolve HTTP 404 issue.');
    }

    echo "[PASS] Recovered post resolves HTTP 404\n";
} finally {
    $repository->remove($fileId);
}
