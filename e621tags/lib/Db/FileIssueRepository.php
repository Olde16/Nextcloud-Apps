<?php

declare(strict_types=1);

namespace OCA\E621Tags\Db;

use OCA\E621Tags\SourcePaths;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class FileIssueRepository
{
    private const TABLE = 'e621tags_issues';
    public const PAGE_SIZE = 100;
    public const INVALID_FILENAME = 'invalid_filename';
    public const NOT_FOUND = 'not_found';

    public function __construct(private IDBConnection $db, private ITimeFactory $time)
    {
    }

    /** Return true only when the issue is new or has changed. */
    public function record(int $fileId, string $source, string $reason, ?int $postId, string $path): bool
    {
        $existing = $this->find($fileId);

        if ($existing !== null &&
            $existing['source'] === $source &&
            $existing['reason'] === $reason &&
            ($existing['post_id'] === null ? null : (int)$existing['post_id']) === $postId &&
            SourcePaths::getRelativePath($existing['path']) === SourcePaths::getRelativePath($path)) {
            return false;
        }

        // Nextcloud's native insert-or-update handles concurrent reports.
        $this->db->setValues(self::TABLE, ['file_id' => $fileId], [
            'source' => $source,
            'reason' => $reason,
            'post_id' => $postId,
            'path' => $path,
            'reported_at' => $this->time->getTime(),
        ]);

        return true;
    }

    public function find(int $fileId): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from(self::TABLE)
            ->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
        $result = $qb->executeQuery();
        $row = $result->fetchAssociative();
        $result->closeCursor();

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function listAfter(int $after): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from(self::TABLE)
            ->where($qb->expr()->gt('file_id', $qb->createNamedParameter($after, IQueryBuilder::PARAM_INT)))
            ->orderBy('file_id', 'ASC')
            ->setMaxResults(self::PAGE_SIZE);
        $result = $qb->executeQuery();
        $rows = [];

        while ($row = $result->fetchAssociative()) {
            $rows[] = $row;
        }

        $result->closeCursor();

        return $rows;
    }

    public function remove(int $fileId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete(self::TABLE)
            ->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }

    /** @param list<int> $postIds */
    public function clearPostFailures(string $source, array $postIds): void
    {
        if ($postIds === []) {
            return;
        }

        $qb = $this->db->getQueryBuilder();
        $qb->delete(self::TABLE)
            ->where($qb->expr()->eq('source', $qb->createNamedParameter($source)))
            ->andWhere($qb->expr()->eq('reason', $qb->createNamedParameter(self::NOT_FOUND)))
            ->andWhere($qb->expr()->in('post_id', $qb->createNamedParameter($postIds, IQueryBuilder::PARAM_INT_ARRAY)))
            ->executeStatement();
    }

    /** A selection must still refer to the exact issue displayed in the UI. */
    public static function revision(array $issue): string
    {
        return hash('sha256', json_encode([
            (string)$issue['file_id'],
            $issue['source'],
            $issue['reason'],
            $issue['post_id'] === null ? null : (string)$issue['post_id'],
            $issue['path'],
            (string)$issue['reported_at'],
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
