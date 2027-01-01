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
        public function info(string $message, array $context = []): void;
        public function error(string $message, array $context = []): void;
        public function warning(string $message, array $context = []): void;
    }
}
namespace OCA\E621Tags\Db {
    class ApiDataService {
        public array $links = [];
        public array $removedOldLinks = [];
        public bool $refreshed = false;

        public function findPostBySourceAndPostId(string $source, int $postId): ?array {
            return $source === 'e621' && $postId === 123 ? ['id' => 1, 'source' => 'e621', 'post_id' => 123, 'rating' => 's', 'change_seq' => 1] : null;
        }
        public function linkFile(int $recordId, int $fileId): void {
            $this->links[] = [$recordId, $fileId];
        }
        public function findPostByRecordId(int $recordId): ?array {
            return $recordId === 1 ? ['source' => 'e621', 'post_id' => 123, 'rating' => 's'] : null;
        }
        public function getTags(int $recordId): array {
            return $recordId === 1 ? ['general' => [$this->refreshed ? 'fresh' : 'sample']] : ['franchise' => ['series']];
        }
        public function getLinkedPostsForFile(int $fileId): array {
            return [['id' => 2, 'source' => 'e6ai', 'rating' => 's'], ['id' => 1, 'source' => 'e621', 'rating' => 's']];
        }
        public function removeOtherFileLinks(int $fileId, int $recordId): void { $this->removedOldLinks[] = [$fileId, $recordId]; }
        public function refreshPost(string $source, int $postId, array $post): void { $this->refreshed = true; }
        public function getLinkedFileIds(int $recordId): array { return [1, 13]; }
        public function markChecked(int $recordId): void {}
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

        public function find(int $fileId): ?array { return $this->issues[$fileId] ?? null; }
        public static function revision(array $issue): string { return hash('sha256', json_encode($issue)); }
        public function remove(int $fileId): void {
            unset($this->issues[$fileId]);
        }
    }
}
namespace OCA\E621Tags {
    class Queue {
        public array $jobs = [];
        public function addFileTagUpdate(int $recordId, int $fileId, array $obsoleteTags): void { $this->jobs[] = [$recordId, $fileId, $obsoleteTags]; }
    }
    class E621Service {
        public bool $allowFresh = false;
        public function getPost(int $id): array {
            if ($id === 5) {
                throw new PostNotFoundException('HTTP 404');
            }
            if ($id === 123 && $this->allowFresh) {
                return ['id' => 123, 'change_seq' => 2, 'rating' => 's', 'tags' => ['general' => ['fresh']]];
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
        public array $replaced = [];
        public function hasProcessed(int $id): bool { return in_array($id, $this->processed, true); }
        public function addTags(int $id, array $tags): void { $this->applied[$id] = $tags; }
        public function replaceTags(int $id, array $tags, array $obsoleteTags): void {
            $this->replaced[$id] = [$tags, $obsoleteTags];
        }
        public function markProcessed(int $id): void { $this->processed[] = $id; }
    }
}
namespace {
    require_once __DIR__ . '/../lib/Config.php';
    require_once __DIR__ . '/../lib/TagSelection.php';
    require_once __DIR__ . '/../lib/SourcePaths.php';
    require_once __DIR__ . '/../lib/FilenameParser.php';
    require_once __DIR__ . '/../lib/PostNotFoundException.php';
    require_once __DIR__ . '/../lib/SourceFiles.php';
    require_once __DIR__ . '/../lib/PostLookupService.php';
    require_once __DIR__ . '/../lib/FileIssueService.php';
    require_once __DIR__ . '/../lib/StoredPostUpdater.php';
    require_once __DIR__ . '/../lib/PostTagJob.php';
    require_once __DIR__ . '/../lib/RefreshFileTags.php';
    require_once __DIR__ . '/../lib/TagFromE621.php';
    require_once __DIR__ . '/../lib/TagFromFloofgens.php';

    use OCA\E621Tags\Config;
    use OCA\E621Tags\SourceFiles;
    use OCA\E621Tags\PostLookupService;
    use OCA\E621Tags\RefreshFileTags;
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
    use OCA\E621Tags\StoredPostUpdater;
    use OCA\E621Tags\Queue;
    use OCP\Files\File;

    $config = new Config(new class implements \OCP\IConfig {
        public function getAppValue(string $app, string $key, string $default): string {
            return $default;
        }
    });
    $folder = new class implements \OCP\Files\IRootFolder {
        private array $lookups = [];
        public function getById(int $id): array {
            $this->lookups[$id] = ($this->lookups[$id] ?? 0) + 1;
            $root = '/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/';
            return match ($id) {
                1 => [new File($root . 'TWS_DB/123.jpg', 1)],
                2 => [new File($root . 'TWS_AI_DB/456.jpg', 2)],
                3 => [new File($root . 'sorted/789.jpg', 3)],
                4 => [new File($root . 'TWS_DB/character_name-3.jpg', 4)],
                5 => [new File($root . 'sorted/character_name-3.jpg', 5)],
                6 => [new File($root . 'TWS_AI_DB/artist3d.jpg', 6)],
                7 => [new File($root . 'TWS_DB/5.jpg', 7)],
                8 => [new File($root . 'TWS_DB/456.jpg', 8)],
                9 => [new File($root . 'sorted/123.jpg', 9), new File($root . 'TWS_DB/123.jpg', 9)],
                10 => [new File($root . 'TWS_AI_DB/123.jpg', 10)],
                11 => [new File($root . ($this->lookups[11] === 1 ? 'TWS_AI_DB/456.jpg' : 'sorted/456.jpg'), 11)],
                12 => [new File($root . ($this->lookups[12] === 1 ? 'TWS_DB/5.jpg' : 'sorted/5.jpg'), 12)],
                13 => [new File($root . 'TWS_DB/123.jpg', 13)],
                default => [],
            };
        }
    };
    $database = new ApiDataService();
    $tags = new FileTagService();
    $logger = new class implements \Psr\Log\LoggerInterface {
        public array $warnings = [];
        public array $issueInfos = [];
        public function info(string $message, array $context = []): void {
            if (($context['app'] ?? null) === 'e621tags') {
                $this->issueInfos[] = [$message, $context];
            }
        }
        public function error(string $message, array $context = []): void {}
        public function warning(string $message, array $context = []): void { $this->warnings[] = [$message, $context]; }
    };
    $issueRepository = new FileIssueRepository();
    $sourceFiles = new SourceFiles($folder, new FilenameParser());
    $fileIssues = new FileIssueService($issueRepository, new FilenameParser(), $sourceFiles, $logger);
    $api = new E621Service();
    $queue = new Queue();
    $dependencies = [
        new class implements \OCP\AppFramework\Utility\ITimeFactory {},
        $logger,
        $sourceFiles, $tags, $fileIssues, new PostLookupService($api, new E6aiService()),
        $database, new TagSelection($config),
        new StoredPostUpdater($database, $queue, new TagSelection($config)),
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
    $run->invoke($e6ai, ['fileId' => 11]);
    $run->invoke($e621, ['fileId' => 12]);

    if ($tags->applied !== [
        1 => ['sample', 'rating:safe'],
        2 => ['series', 'rating:safe'],
    ] || $tags->processed !== [1, 2] || $database->links !== [[1, 1], [2, 2]]) {
        throw new RuntimeException('Unexpected tagging of cached, new, moved or already processed files.');
    }

    $expectedInfos = [
        ['e621Tags: ignored file 4 without a valid post ID: "/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB/character_name-3.jpg"', ['app' => 'e621tags']],
        ['e621Tags: ignored file 6 without a valid post ID: "/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_AI_DB/artist3d.jpg"', ['app' => 'e621tags']],
        ['e621Tags: ignored file 7 with HTTP 404 for post 5: "/test/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB/5.jpg"', ['app' => 'e621tags']],
    ];

    if ($logger->issueInfos !== $expectedInfos || $logger->warnings !== []) {
        throw new RuntimeException('Invalid files inside the source folders must log at Info with their complete paths; unrelated paths must stay silent.');
    }

    if (count($issueRepository->issues) !== 3 ||
        $issueRepository->issues[7][1] !== FileIssueRepository::NOT_FOUND ||
        $issueRepository->issues[7][2] !== 5) {
        throw new RuntimeException('Each rejected file and HTTP 404 must be listed only once.');
    }

    echo "[PASS] Cached and new posts are tagged once; other paths are ignored\n";
    echo "[PASS] Rejected files and HTTP 404 are reported once at Info with full paths; unrelated paths stay silent\n";

    $refresh = new RefreshFileTags(
        new class implements \OCP\AppFramework\Utility\ITimeFactory {},
        $logger, $sourceFiles, $tags, $database, new TagSelection($config),
    );
    $refreshRun = new ReflectionMethod(RefreshFileTags::class, 'run');

    // Only the matching file (including a later matching shared mount) may
    // receive tags; moved files, other sources and changed filenames must not.
    foreach ([1, 2, 3, 4, 8, 9, 10] as $fileId) {
        $refreshRun->invoke($refresh, [
            'postRecordId' => 1,
            'fileId' => $fileId,
            'obsoleteTags' => ['old'],
        ]);
    }

    if ($tags->replaced !== [
        1 => [['sample', 'rating:safe'], ['old']],
        9 => [['sample', 'rating:safe'], ['old']],
    ] || $logger->warnings !== []) {
        throw new RuntimeException('Refresh must only update files with the matching source and post ID.');
    }

    echo "[PASS] File tag refresh ignores other sources, moved files and changed filenames\n";
    // A formerly processed file with a corrected name must use a fresh request.
    $tags->processed[] = 13;
    $issueRepository->issues[13] = ['e621', FileIssueRepository::INVALID_FILENAME, null, '/old/name.jpg'];
    $revision = FileIssueRepository::revision($issueRepository->issues[13]);
    $run->invoke($e621, ['fileId' => 13, 'postId' => 123, 'recheckRevision' => str_repeat('0', 64)]);
    if ($database->refreshed || !isset($issueRepository->issues[13])) {
        throw new RuntimeException('Stale recheck must not touch the file.');
    }

    $api->allowFresh = true;
    $run->invoke($e621, ['fileId' => 13, 'postId' => 123, 'recheckRevision' => $revision]);
    if (!$database->refreshed || isset($issueRepository->issues[13]) ||
        $tags->replaced[13] !== [['fresh', 'rating:safe'], ['sample', 'series', 'rating:safe']] ||
        $database->removedOldLinks !== [[13, 1]] || $queue->jobs !== [[1, 1, ['sample']], [1, 13, ['sample']]]) {
        throw new RuntimeException('Recheck must verify a cached post, correct the selected file and retain other updates.');
    }

    $run->invoke($e621, ['fileId' => 7, 'postId' => 5, 'recheckRevision' => FileIssueRepository::revision($issueRepository->issues[7])]);
    if (!isset($issueRepository->issues[7])) {
        throw new RuntimeException('Still missing posts must stay in the issue list.');
    }

    echo "[PASS] Manual recheck verifies fresh metadata, bypasses the marker, and retains genuine issues\n";
    echo "Post tag job test: OK\n";
}
