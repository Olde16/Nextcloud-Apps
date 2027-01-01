<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use OCP\SystemTag\TagAlreadyExistsException;
use OCP\SystemTag\TagNotFoundException;
use Psr\Log\LoggerInterface;

class FileTagService
{
    private const OBJECT_TYPE = 'files';
    private const PROCESSED_TAG = 'Tagged by e621TagSystem';

    /** @var array<string, ISystemTag> */
    private array $tagCache = [];
    private ?ISystemTag $processedTag = null;

    public function __construct(
        private ISystemTagManager $tagManager,
        private ISystemTagObjectMapper $tagObjectMapper,
        private LoggerInterface $logger,
    ) {
    }

    public function hasProcessed(int $fileId): bool
    {
        return $this->haveAllProcessed([$fileId]);
    }

    /** @param list<int> $fileIds */
    public function haveAllProcessed(array $fileIds): bool
    {
        if ($fileIds === []) {
            return true;
        }

        return $this->tagObjectMapper->haveTag(
            array_values(array_unique(array_map('strval', $fileIds))),
            self::OBJECT_TYPE,
            $this->getProcessedTag()->getId(),
        );
    }

    /**
     * Return only unprocessed files. The all-processed fast path avoids
     * loading tag assignments; a mixed batch requires just one extra lookup.
     *
     * @param list<int> $fileIds
     * @return list<int>
     */
    public function getUnprocessedFileIds(array $fileIds): array
    {
        if ($this->haveAllProcessed($fileIds)) {
            return [];
        }

        $marker = $this->getProcessedTag()->getId();
        $assignments = $this->tagObjectMapper->getTagIdsForObjects(
            array_values(array_unique(array_map('strval', $fileIds))),
            self::OBJECT_TYPE,
        );

        return array_values(array_filter($fileIds, static fn(int $id): bool =>
            !in_array($marker, $assignments[(string)$id] ?? [], true)
        ));
    }

    /** @param list<string> $tags */
    public function addTags(int $fileId, array $tags): void
    {
        $tagIds = $this->resolveTagIds($tags, true);

        if ($tagIds !== []) {
            $this->tagObjectMapper->assignTags((string)$fileId, self::OBJECT_TYPE, $tagIds);
        }
    }

    /**
     * Apply the current API tags and remove only obsolete API tags.
     * Other tags on the file, including the processed marker, are preserved.
     *
     * @param list<string> $tags
     * @param list<string> $obsoleteTags
     */
    public function replaceTags(int $fileId, array $tags, array $obsoleteTags = []): void
    {
        $desiredIds = $this->resolveTagIds($tags, true);
        $obsoleteIds = $this->resolveTagIds($obsoleteTags, false);

        if ($desiredIds !== []) {
            // Assign first so a failure doesn't remove existing tags prematurely.
            $this->tagObjectMapper->assignTags((string)$fileId, self::OBJECT_TYPE, $desiredIds);
        }

        if ($obsoleteIds !== []) {
            $assigned = $this->tagObjectMapper->getTagIdsForObjects(
                [(string)$fileId],
                self::OBJECT_TYPE,
            )[(string)$fileId] ?? [];

            $removeIds = array_values(array_intersect(
                array_diff($obsoleteIds, $desiredIds),
                $assigned,
            ));

            if ($removeIds !== []) {
                $this->tagObjectMapper->unassignTags((string)$fileId, self::OBJECT_TYPE, $removeIds);
            }
        }

        $this->markProcessed($fileId);
    }

    public function markProcessed(int $fileId): void
    {
        $this->tagObjectMapper->assignTags(
            (string)$fileId,
            self::OBJECT_TYPE,
            $this->getProcessedTag()->getId(),
        );
    }

    private function getProcessedTag(): ISystemTag
    {
        if ($this->processedTag !== null) {
            return $this->processedTag;
        }

        try {
            $this->processedTag = $this->tagManager->getTag(self::PROCESSED_TAG, true, false);
        } catch (TagNotFoundException) {
            try {
                $this->processedTag = $this->tagManager->createTag(self::PROCESSED_TAG, true, false);
            } catch (TagAlreadyExistsException) {
                $this->processedTag = $this->tagManager->getTag(self::PROCESSED_TAG, true, false);
            }
        }

        return $this->processedTag;
    }

    /**
     * @param list<string> $tags
     * @return list<string>
     */
    private function resolveTagIds(array $tags, bool $create): array
    {
        $ids = [];

        foreach ($tags as $tagName) {
            if (!is_string($tagName)) {
                continue;
            }

            $tagName = trim($tagName);

            if ($tagName === '' || strcasecmp($tagName, self::PROCESSED_TAG) === 0) {
                continue;
            }

            $tag = $this->findPublicTag($tagName);

            if ($tag === null && $create) {
                try {
                    $tag = $this->tagManager->createTag($tagName, true, true);
                    $this->tagCache[mb_strtolower($tagName)] = $tag;
                } catch (TagAlreadyExistsException) {
                    // A concurrent job may have created it, or a protected tag
                    // with the same name already exists. Never assign the latter.
                    $tag = $this->findPublicTag($tagName);

                    if ($tag === null) {
                        $this->logger->warning('e621Tags: API tag conflicts with an existing system tag');
                    }
                }
            }

            if ($tag !== null) {
                $ids[] = $tag->getId();
            }
        }

        return array_values(array_unique($ids));
    }

    private function findPublicTag(string $name): ?ISystemTag
    {
        $key = mb_strtolower($name);

        if (isset($this->tagCache[$key])) {
            return $this->tagCache[$key];
        }

        try {
            $tag = $this->tagManager->getTag($name, true, true);

            return $this->tagCache[$key] = $tag;
        } catch (TagNotFoundException) {
            // Preserve case-insensitive matching without loading every system tag.
            foreach ($this->tagManager->getAllTags(true, $name) as $tag) {
                if ($tag->isUserAssignable() && mb_strtolower($tag->getName()) === $key) {
                    return $this->tagCache[$key] = $tag;
                }
            }
        }

        return null;
    }
}
