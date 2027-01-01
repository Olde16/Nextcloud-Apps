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
        public function __construct(private string $path, private int $id = 0) {}
        public function getId(): int { return $this->id; }
        public function getPath(): string { return $this->path; }
        public function getName(): string { return basename($this->path); }
    }
}
namespace Psr\Log {
    interface LoggerInterface {
        public function info(string $message): void;
        public function error(string $message, array $context = []): void;
        public function warning(string $message, array $context = []): void;
    }
}
namespace OCA\E621Tags\Db {
    class ApiDataService {
        public array $links = [];

        public function findPostBySourceAndPostId(string $source, int $postId): ?array {
            return $source === 'e621' && $postId === 123 ? ['id' => 1, 'rating' => 's'] : null;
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

    class FileIssueRepository {
        public const INVALID_FILENAME = 'invalid_filename';
        public const NOT_FOUND = 'not_found';
        public array $issues = [];

        public function record(int $fileId, string $source, string $reason, ?int $postId, string $path): bool {
            $issue = [$source, $reason, $postId, $path];
            if (($this->issues[$fileId] ?? null) === $issue) {
                return false;
            }
            $this->issues[$fileId] = $issue;
            return true;
        }

        public function remove(int $fileId): void {
            unset($this->issues[$fileId]);
        }
    }
}
namespace OCA\E621Tags {
    class E621Service {
        public function getPost(int $id): array {
            if ($id === 5) {
                throw new PostNotFoundException('HTTP 404');
            }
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
    require_once __DIR__ . '/../lib/PostNotFoundException.php';
    require_once __DIR__ . '/../lib/FileIssueService.php';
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
    use OCA\E621Tags\FileIssueService;
    use OCA\E621Tags\Db\FileIssueRepository;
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
                4 => [new File($root . 'TWS_DB/character_name-3.jpg', 4)],
                5 => [new File($root . 'sorted/character_name-3.jpg')],
                6 => [new File($root . 'TWS_AI_DB/artist3d.jpg', 6)],
                7 => [new File($root . 'TWS_DB/5.jpg', 7)],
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
        public function warning(string $message, array $context = []): void { $this->warnings[] = [$message, $context]; }
    };
    $issueRepository = new FileIssueRepository();
    $fileIssues = new FileIssueService($issueRepository, new FilenameParser(), $folder, $logger);
    $dependencies = [
        new class implements \OCP\AppFramework\Utility\ITimeFactory {},
        $logger,
        $folder, $tags, $fileIssues, new E621Service(), new E6aiService(),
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
    $run->invoke($e621, ['fileId' => 4]);
    $run->invoke($e621, ['fileId' => 7]);
    $run->invoke($e621, ['fileId' => 7]);

    if ($tags->applied !== [
        1 => ['sample', 'rating:safe'],
        2 => ['series', 'rating:safe'],
    ] || $tags->processed !== [1, 2] || $database->links !== [[1, 1], [2, 2]]) {
        throw new RuntimeException('Unexpected tagging of cached, new, moved or already processed files.');
    }

    $expectedWarnings = [
        ['e621Tags: ignored file 4 without a valid post ID: "/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB/character_name-3.jpg"', ['app' => 'e621tags']],
        ['e621Tags: ignored file 6 without a valid post ID: "/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_AI_DB/artist3d.jpg"', ['app' => 'e621tags']],
        ['e621Tags: ignored file 7 with HTTP 404 for post 5: "/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB/5.jpg"', ['app' => 'e621tags']],
    ];

    if ($logger->warnings !== $expectedWarnings) {
        throw new RuntimeException('Invalid files inside the source folders must warn with their complete paths; unrelated paths must stay silent.');
    }

    if (count($issueRepository->issues) !== 3 ||
        $issueRepository->issues[7][1] !== FileIssueRepository::NOT_FOUND ||
        $issueRepository->issues[7][2] !== 5) {
        throw new RuntimeException('Each rejected file and HTTP 404 must be listed only once.');
    }

    echo "[PASS] Cached and new posts are tagged once; other paths are ignored\n";
    echo "[PASS] Rejected files and HTTP 404 are reported once with full paths; unrelated paths stay silent\n";
    echo "Post tag job test: OK\n";
}
