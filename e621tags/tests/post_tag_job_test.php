<?php

declare(strict_types=1);

namespace OCP {
    interface IConfig {
        public function getAppValue(string $app, string $key, string $default): string;
    }
}
namespace OCP\AppFramework\Utility {
    interface ITimeFactory {}
}
namespace OCP\BackgroundJob {
    class QueuedJob {
        public function __construct(\OCP\AppFramework\Utility\ITimeFactory $time) {}
        protected function setAllowParallelRuns(bool $allow): void {}
    }
}
namespace OCP\Files {
    interface IRootFolder {
        public function getById(int $id): array;
    }
    class File {
        public function __construct(private string $path) {}
        public function getPath(): string { return $this->path; }
        public function getName(): string { return basename($this->path); }
    }
}
namespace Psr\Log {
    interface LoggerInterface {
        public function info(string $message): void;
        public function error(string $message, array $context = []): void;
        public function warning(string $message): void;
    }
}
namespace OCA\E621Tags\Db {
    class ApiDataService {
        public array $links = [];

        public function findPostBySourceAndPostId(string $source, int $postId): ?array {
            return $source === 'e621' ? ['id' => 1, 'rating' => 's'] : null;
        }
        public function linkFile(int $recordId, int $fileId): void {
            $this->links[] = [$recordId, $fileId];
        }
        public function getTags(int $recordId): array {
            return $recordId === 1 ? ['general' => ['sample']] : ['franchise' => ['series']];
        }
        public function savePost(string $source, int $fileId, int $postId, array $post): int {
            $this->links[] = [2, $fileId];
            return 2;
        }
    }
}
namespace OCA\E621Tags {
    class E621Service {
        public function getPost(int $id): array {
            throw new \RuntimeException('Cached post must not require another request.');
        }
    }
    class E6aiService {
        public function getPost(int $id): array {
            return ['id' => $id, 'rating' => 's', 'tags' => ['franchise' => ['series']]];
        }
    }
    class FileTagService {
        public array $applied = [];
        public array $processed = [];
        public function hasProcessed(int $id): bool { return in_array($id, $this->processed, true); }
        public function addTags(int $id, array $tags): void { $this->applied[$id] = $tags; }
        public function markProcessed(int $id): void { $this->processed[] = $id; }
    }
}
namespace {
    require_once __DIR__ . '/../lib/Config.php';
    require_once __DIR__ . '/../lib/TagSelection.php';
    require_once __DIR__ . '/../lib/SourcePaths.php';
    require_once __DIR__ . '/../lib/FilenameParser.php';
    require_once __DIR__ . '/../lib/PostTagJob.php';
    require_once __DIR__ . '/../lib/TagFromE621.php';
    require_once __DIR__ . '/../lib/TagFromFloofgens.php';

    use OCA\E621Tags\Config;
    use OCA\E621Tags\Db\ApiDataService;
    use OCA\E621Tags\E621Service;
    use OCA\E621Tags\E6aiService;
    use OCA\E621Tags\TagFromE621;
    use OCA\E621Tags\TagFromFloofgens;
    use OCA\E621Tags\FileTagService;
    use OCA\E621Tags\FilenameParser;
    use OCA\E621Tags\TagSelection;
    use OCP\Files\File;

    $config = new Config(new class implements \OCP\IConfig {
        public function getAppValue(string $app, string $key, string $default): string {
            return $default;
        }
    });
    $folder = new class implements \OCP\Files\IRootFolder {
        public function getById(int $id): array {
            $root = '/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/';
            return match ($id) {
                1 => [new File($root . 'TWS_DB/123.jpg')],
                2 => [new File($root . 'TWS_AI_DB/456.jpg')],
                3 => [new File($root . 'sorted/789.jpg')],
                4 => [new File($root . 'TWS_DB/character_name-3.jpg')],
                5 => [new File($root . 'sorted/character_name-3.jpg')],
                6 => [new File($root . 'TWS_AI_DB/artist3d.jpg')],
                default => [],
            };
        }
    };
    $database = new ApiDataService();
    $tags = new FileTagService();
    $logger = new class implements \Psr\Log\LoggerInterface {
        public array $warnings = [];
        public function info(string $message): void {}
        public function error(string $message, array $context = []): void {}
        public function warning(string $message): void { $this->warnings[] = $message; }
    };
    $dependencies = [
        new class implements \OCP\AppFramework\Utility\ITimeFactory {},
        $logger,
        $folder, $tags, new FilenameParser(), new E621Service(), new E6aiService(),
        $database, new TagSelection($config),
    ];

    $e621 = new TagFromE621(...$dependencies);
    $e6ai = new TagFromFloofgens(...$dependencies);
    $run = new ReflectionMethod(\OCA\E621Tags\PostTagJob::class, 'run');
    $run->invoke($e621, ['fileId' => 1]);
    $run->invoke($e6ai, ['fileId' => 2]);
    $run->invoke($e621, ['fileId' => 3]);
    $run->invoke($e621, ['fileId' => 2]);
    $run->invoke($e621, ['fileId' => 1]);
    $run->invoke($e621, ['fileId' => 4]);
    $run->invoke($e621, ['fileId' => 5]);
    $run->invoke($e6ai, ['fileId' => 6]);

    if ($tags->applied !== [
        1 => ['sample', 'rating:safe'],
        2 => ['series', 'rating:safe'],
    ] || $tags->processed !== [1, 2] || $database->links !== [[1, 1], [2, 2]]) {
        throw new RuntimeException('Unexpected tagging of cached, new, moved or already processed files.');
    }

    $expectedWarnings = [
        'e621Tags: ignored file without a valid post ID: "/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB/character_name-3.jpg"',
        'e621Tags: ignored file without a valid post ID: "/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_AI_DB/artist3d.jpg"',
    ];

    if ($logger->warnings !== $expectedWarnings) {
        throw new RuntimeException('Invalid files inside the source folders must warn with their complete paths; unrelated paths must stay silent.');
    }

    echo "[PASS] Cached and new posts are tagged once; other paths are ignored\n";
    echo "[PASS] Rejected files in both source folders produce full-path warnings; other paths stay silent\n";
    echo "Post tag job test: OK\n";
}
