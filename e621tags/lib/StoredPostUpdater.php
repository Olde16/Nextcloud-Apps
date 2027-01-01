<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCA\E621Tags\Db\ApiDataService;

class StoredPostUpdater
{
    public function __construct(
        private ApiDataService $apiDataService,
        private Queue $queue,
        private TagSelection $tagSelection,
    ) {
    }

    /**
     * Refresh a cached post and schedule updates for linked files.
     * Return null when unchanged, otherwise the obsolete API tags.
     * A file being rechecked directly does not need another queued update.
     *
     * @return list<string>|null
     */
    public function update(array $record, array $post, ?int $directFileId = null): ?array
    {
        $recordId = (int)$record['id'];
        $source = (string)$record['source'];
        $postId = (int)$record['post_id'];

        if (!$this->hasChanged($record, $post)) {
            $this->apiDataService->markChecked($recordId);
            return null;
        }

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
            if ($fileId !== $directFileId) {
                $this->queue->addFileTagUpdate($recordId, $fileId, $obsoleteTags);
            }
        }

        return $obsoleteTags;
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
