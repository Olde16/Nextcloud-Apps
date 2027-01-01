<?php

declare(strict_types=1);

namespace Psr\Log {
    interface LoggerInterface
    {
        public function warning(string $message): void;
    }
}

namespace OCP\SystemTag {
    interface ISystemTag
    {
        public function getId(): string;
        public function getName(): string;
        public function isUserAssignable(): bool;
    }

    interface ISystemTagManager {}
    interface ISystemTagObjectMapper {}
    class TagNotFoundException extends \RuntimeException {}
    class TagAlreadyExistsException extends \RuntimeException {}
}

namespace {
    require_once __DIR__ . '/../lib/FileTagService.php';

    use OCA\E621Tags\FileTagService;
    use OCP\SystemTag\ISystemTag;
    use OCP\SystemTag\TagAlreadyExistsException;
    use OCP\SystemTag\TagNotFoundException;

    class TestTag implements ISystemTag
    {
        public function __construct(
            private string $id,
            private string $name,
            public bool $visible = true,
            private bool $assignable = true,
        ) {
        }

        public function getId(): string
        {
            return $this->id;
        }

        public function getName(): string
        {
            return $this->name;
        }

        public function isUserAssignable(): bool
        {
            return $this->assignable;
        }
    }

    class TestManager implements \OCP\SystemTag\ISystemTagManager
    {
        /** @var list<TestTag> */
        public array $tags = [];
        public int $searches = 0;

        public function getTag(string $name, bool $visible, bool $assignable): ISystemTag
        {
            foreach ($this->tags as $tag) {
                if ($tag->getName() === $name && $tag->visible === $visible && $tag->isUserAssignable() === $assignable) {
                    return $tag;
                }
            }

            throw new TagNotFoundException();
        }

        public function getAllTags(bool $visible, string $pattern): array
        {
            $this->searches++;
            return array_filter($this->tags, static fn(TestTag $tag) =>
                $tag->visible === $visible && stripos($tag->getName(), $pattern) !== false
            );
        }

        public function createTag(string $name, bool $visible, bool $assignable): ISystemTag
        {
            foreach ($this->tags as $tag) {
                if (strcasecmp($tag->getName(), $name) === 0) {
                    throw new TagAlreadyExistsException();
                }
            }

            $tag = new TestTag((string)(count($this->tags) + 1), $name, $visible, $assignable);
            $this->tags[] = $tag;

            return $tag;
        }
    }

    class TestMapper implements \OCP\SystemTag\ISystemTagObjectMapper
    {
        public array $assigned = [];

        public int $markerChecks = 0;
        public int $assignmentLookups = 0;

        public function haveTag(string|array $files, string $type, string $id): bool
        {
            $this->markerChecks++;

            foreach ((array)$files as $file) {
                if (!in_array($id, $this->assigned[$file] ?? [], true)) {
                    return false;
                }
            }

            return true;
        }

        public function assignTags(string $file, string $type, array|string $ids): void
        {
            $this->assigned[$file] = array_values(array_unique(array_merge(
                $this->assigned[$file] ?? [], (array)$ids
            )));
        }

        public function getTagIdsForObjects(array $files, string $type): array
        {
            $this->assignmentLookups++;
            return $this->assigned;
        }

        public function unassignTags(string $file, string $type, array $ids): void
        {
            $this->assigned[$file] = array_values(array_diff($this->assigned[$file], $ids));
        }
    }

    class TestLogger implements \Psr\Log\LoggerInterface
    {
        public function warning(string $message): void {}
    }

    function check(bool $condition, string $name): void
    {
        if (!$condition) {
            throw new RuntimeException('FAIL: ' . $name);
        }
        echo "[PASS] {$name}\n";
    }

    $manager = new TestManager();
    $manager->tags = [
        new TestTag('1', 'Tagged by e621TagSystem', true, false),
        new TestTag('2', 'old_tag'),
        new TestTag('3', 'manual_tag'),
        new TestTag('4', 'protected_tag', true, false),
        new TestTag('5', 'Existing_Tag'),
    ];

    $mapper = new TestMapper();
    $mapper->assigned['42'] = ['1', '2', '3'];
    $service = new FileTagService($manager, $mapper, new TestLogger());

    check($service->hasProcessed(42) && $manager->searches === 0, 'Marker lookup does not load all tags');

    $mapper->assigned['43'] = ['1'];
    $mapper->markerChecks = 0;
    check($service->haveAllProcessed([]) && $mapper->markerChecks === 0, 'Empty marker batch needs no query');
    check($service->haveAllProcessed([42, 43, 42]) && $mapper->markerChecks === 1, 'Processed marker batch uses one lookup');
    check(!$service->haveAllProcessed([42, 44]), 'Mixed marker batch identifies unprocessed files');

    check($service->getUnprocessedFileIds([42, 43]) === [] && $mapper->assignmentLookups === 0, 'All-processed batch avoids fetching assignments');
    check($service->getUnprocessedFileIds([42, 43, 44, 45]) === [44, 45] && $mapper->assignmentLookups === 1,
        'Mixed batch uses one assignment lookup for all unprocessed files');

    $service->replaceTags(42, ['new_tag', 'existing_tag', 'protected_tag'], ['old_tag', 'missing_tag']);
    check(!in_array('2', $mapper->assigned['42'], true), 'Obsolete API tag removed');
    check(in_array('3', $mapper->assigned['42'], true), 'Manual tag preserved');
    check(in_array('1', $mapper->assigned['42'], true), 'Marker preserved');
    check(!in_array('4', $mapper->assigned['42'], true), 'Protected tag not assigned');
    check(in_array('5', $mapper->assigned['42'], true), 'Existing case-insensitive tag reused');
    check(in_array('6', $mapper->assigned['42'], true), 'New API tag assigned');
    check(count($manager->tags) === 6, 'Obsolete missing tag not created');

    $service->replaceTags(42, ['new_tag']);
    check(in_array('3', $mapper->assigned['42'], true), 'Legacy job without obsolete tags does not delete assignments');

    echo "File tag service test: OK\n";
}
