<?php

declare(strict_types=1);

namespace OCP {
    interface IUserSession { public function getUser(): ?object; }
    interface IRequest {}
}
namespace OCP\Files {
    interface IRootFolder { public function getUserFolder(string $uid): object; }
    class File {
        public bool $readable = true;
        public function __construct(private int $id, public string $path) {}
        public function getId(): int { return $this->id; }
        public function getPath(): string { return $this->path; }
        public function getName(): string { return basename($this->path); }
        public function isReadable(): bool { return $this->readable; }
    }
}
namespace OCP\AppFramework {
    class Controller {
        public function __construct(string $app, \OCP\IRequest $request) {}
    }
    class Http {
        public const STATUS_BAD_REQUEST = 400;
        public const STATUS_FORBIDDEN = 403;
    }
}
namespace OCP\AppFramework\Http {
    class JSONResponse {
        public function __construct(public array $data, public int $status = 200) {}
    }
}
namespace Psr\Log {
    interface LoggerInterface { public function error(string $message, array $context = []): void; }
}
namespace OCA\E621Tags {
    class Config {
        public bool $enabled = true;
        public function isSourceEnabled(string $source): bool { return $this->enabled; }
    }
    class FileIssueService {
        public array $invalid = [];
        public function reportInvalidFilename(\OCP\Files\File $file): void { $this->invalid[] = $file->getId(); }
    }
    class Queue {
        public array $jobs = [];
        public function addRecheck(string $source, int $fileId, int $postId, string $revision): bool {
            $job = [$source, $fileId, $postId, $revision];
            if (in_array($job, $this->jobs, true)) {
                return false;
            }
            $this->jobs[] = $job;
            return true;
        }
    }
    class IssueTrashService {
        public function isTrashEnabled(): bool { return false; }
        public function moveToTrash(int $fileId, string $revision): string {
            throw new \RuntimeException('Rechecking must never move files');
        }
    }
}
namespace {
    require_once __DIR__ . '/../lib/SourcePaths.php';
    require_once __DIR__ . '/../lib/FilenameParser.php';
    require_once __DIR__ . '/../lib/Db/FileIssueRepository.php';
    require_once __DIR__ . '/../lib/IssueRecheckService.php';
    require_once __DIR__ . '/../lib/Controller/IssuesController.php';

    use OCA\E621Tags\Config;
    use OCA\E621Tags\Db\FileIssueRepository;
    use OCA\E621Tags\FileIssueService;
    use OCA\E621Tags\FilenameParser;
    use OCA\E621Tags\IssueRecheckService;
    use OCA\E621Tags\IssueTrashService;
    use OCA\E621Tags\Controller\IssuesController;
    use OCA\E621Tags\Queue;
    use OCP\Files\File;

    function check(bool $condition, string $name): void {
        if (!$condition) {
            throw new RuntimeException('FAIL: ' . $name);
        }
        echo "[PASS] {$name}\n";
    }

    $path = '/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB/';
    $issue = [
        'file_id' => 42, 'source' => 'e621', 'reason' => FileIssueRepository::INVALID_FILENAME,
        'post_id' => null, 'path' => '/other' . $path . 'artist.jpg', 'reported_at' => 100,
    ];
    $revision = FileIssueRepository::revision($issue);
    $repository = new class($issue) extends FileIssueRepository {
        public function __construct(private array $issue) {}
        public function find(int $fileId): ?array { return $fileId === 42 ? $this->issue : null; }
    };
    $file = new File(42, '/admin' . $path . 'artist.jpg');
    $folder = new class($file) implements \OCP\Files\IRootFolder {
        public function __construct(private File $file) {}
        public function getUserFolder(string $uid): object {
            if ($uid !== 'admin') {
                throw new RuntimeException('Do not impersonate users');
            }
            return $this;
        }
        public function getById(int $id): array { return $id === 42 ? [$this->file] : []; }
    };
    $session = new class implements \OCP\IUserSession {
        public function getUser(): ?object {
            return new class { public function getUID(): string { return 'admin'; } };
        }
    };
    $config = new Config();
    $issues = new FileIssueService();
    $queue = new Queue();
    $service = new IssueRecheckService(
        $repository, $issues, $folder, $session, new FilenameParser(), $config, $queue,
        new class implements \Psr\Log\LoggerInterface {
            public function error(string $message, array $context = []): void {}
        },
    );

    check($service->recheck(43, $revision) === 'gone', 'No issue means no work');
    check($service->recheck(42, str_repeat('0', 64)) === 'changed', 'Stale selection does not queue');
    check($service->recheck(42, $revision) === 'invalid_filename' && $issues->invalid === [42], 'Still-invalid names stay listed');
    $file->path = '/admin' . $path . '123456.jpg';
    $file->readable = false;
    check($service->recheck(42, $revision) === 'not_accessible_or_changed', 'Read permission is required');
    $file->readable = true;
    $config->enabled = false;
    check($service->recheck(42, $revision) === 'source_disabled', 'Disabled source is not queued');
    $config->enabled = true;
    $file->path = '/admin/files/other/123456.jpg';
    check($service->recheck(42, $revision) === 'not_accessible_or_changed', 'Files outside the source stay untouched');
    $file->path = '/admin' . $path . '123456.jpg';

    $controller = new IssuesController(new class implements \OCP\IRequest {}, $repository, new IssueTrashService(), $service);
    $selection = ['file_id' => '42', 'revision' => $revision];
    check($controller->recheck([$selection, ['file_id' => true, 'revision' => $revision]])->status === 400 &&
        $queue->jobs === [], 'Malformed batch rejected before any action');
    check($controller->recheck(array_fill(0, 6, $selection))->status === 400, 'Oversized selection rejected');
    check($controller->recheck([$selection])->data['results'][0]['status'] === 'queued' &&
        $queue->jobs === [['e621', 42, 123456, $revision]], 'Corrected filename queues a recheck even with trash disabled');
    check($controller->recheck([$selection])->data['results'][0]['status'] === 'already_queued' &&
        count($queue->jobs) === 1, 'Duplicate selections do not duplicate jobs');
}
