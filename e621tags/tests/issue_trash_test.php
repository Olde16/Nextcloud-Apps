<?php

declare(strict_types=1);

namespace OCP {
    interface IUserSession { public function getUser(): ?object; }
    class Server {
        public static object $trash;
        public static function get(string $class): object { return self::$trash; }
    }
}
namespace OCP\App {
    interface IAppManager { public function isEnabledForUser(string $app, ?object $user = null): bool; }
}
namespace OCP\Files {
    interface IRootFolder { public function getUserFolder(string $uid): object; }
    class File {
        public bool $deletable = true;
        public int $locks = 0;
        public function __construct(private int $id, public string $path) {}
        public function getId(): int { return $this->id; }
        public function getPath(): string { return $this->path; }
        public function getName(): string { return basename($this->path); }
        public function isDeletable(): bool { return $this->deletable; }
        public function getStorage(): object { return $this; }
        public function getInternalPath(): string { return $this->path; }
        public function lock(int $type): void { $this->locks++; }
        public function unlock(int $type): void { $this->locks--; }
        public function delete(): void { throw new \RuntimeException('Do not use a permanent delete fallback.'); }
    }
}
namespace OCP\Lock {
    interface ILockingProvider { public const LOCK_EXCLUSIVE = 2; }
}
namespace OCP\EventDispatcher {
    interface IEventDispatcher {
        public function dispatchTyped(object $event): void;
        public function dispatch(string $name, object $event): void;
    }
}
namespace OCA\Files_Trashbin\Trash {
    interface ITrashManager {
        public function moveToTrash(object $storage, string $path): bool;
    }
}
namespace OCA\Files_Trashbin\Events {
    class MoveToTrashEvent {
        public bool $allowed = true;
        public function __construct(public object $node) {}
        public function shouldMoveToTrashBin(): bool { return $this->allowed; }
    }
}
namespace Psr\Log {
    interface LoggerInterface {
        public function info(string $message, array $context = []): void;
        public function error(string $message, array $context = []): void;
    }
}
namespace OCA\E621Tags\Db {
    class ApiDataService {
        public array $unlinked = [];
        public function unlinkFile(int $id): void { $this->unlinked[] = $id; }
    }
}
namespace OCA\E621Tags {
    class E621Service {
        public string $state = 'not_found';
        public function getPost(int $id): array {
            return match ($this->state) {
                'not_found' => throw new PostNotFoundException('HTTP 404'),
                'reachable' => ['id' => $id],
                default => throw new \RuntimeException('Temporary API failure'),
            };
        }
    }
    class E6aiService extends E621Service {}
}

namespace {
    require_once __DIR__ . '/../lib/SourcePaths.php';
    require_once __DIR__ . '/../lib/FilenameParser.php';
    require_once __DIR__ . '/../lib/PostNotFoundException.php';
    require_once __DIR__ . '/../lib/Db/FileIssueRepository.php';
    require_once __DIR__ . '/../lib/IssueTrashService.php';

    use OCA\E621Tags\Db\ApiDataService;
    use OCA\E621Tags\Db\FileIssueRepository;
    use OCA\E621Tags\IssueTrashService;
    use OCA\E621Tags\FilenameParser;
    use OCA\E621Tags\E621Service;
    use OCA\E621Tags\E6aiService;
    use OCP\Files\File;
    use OCP\Server;

    function check(bool $condition, string $name): void {
        if (!$condition) {
            throw new RuntimeException('FAIL: ' . $name);
        }
        echo "[PASS] {$name}\n";
    }

    $repository = new class extends FileIssueRepository {
        public array $issues = [];
        public function __construct() {}
        public function find(int $fileId): ?array { return $this->issues[$fileId] ?? null; }
        public function remove(int $fileId): void { unset($this->issues[$fileId]); }
        public function clearPostFailures(string $source, array $postIds): void {
            foreach ($this->issues as $id => $issue) {
                if ($issue['source'] === $source && $issue['reason'] === self::NOT_FOUND && in_array($issue['post_id'], $postIds, true)) {
                    unset($this->issues[$id]);
                }
            }
        }
    };
    $database = new ApiDataService();
    $folder = new class {
        public array $files = [];
        public function getById(int $id): array { return $this->files[$id] ?? []; }
    };
    $root = new class($folder) implements \OCP\Files\IRootFolder {
        public function __construct(private object $folder) {}
        public function getUserFolder(string $uid): object {
            if ($uid !== 'admin') {
                throw new RuntimeException('Never impersonate other users.');
            }
            return $this->folder;
        }
    };
    $session = new class implements \OCP\IUserSession {
        public function getUser(): ?object {
            return new class { public function getUID(): string { return 'admin'; } };
        }
    };
    $apps = new class implements \OCP\App\IAppManager {
        public bool $enabled = true;
        public function isEnabledForUser(string $app, ?object $user = null): bool { return $this->enabled; }
    };
    $events = new class implements \OCP\EventDispatcher\IEventDispatcher {
        public bool $allow = true;
        public function dispatchTyped(object $event): void { $event->allowed = $this->allow; }
        public function dispatch(string $name, object $event): void {}
    };
    $trash = new class implements \OCA\Files_Trashbin\Trash\ITrashManager {
        public bool $success = true;
        public array $moves = [];
        public function moveToTrash(object $storage, string $path): bool {
            if ($this->success) {
                $this->moves[] = $storage->getId();
            }
            return $this->success;
        }
    };
    Server::$trash = $trash;
    $api = new E621Service();
    $service = new IssueTrashService(
        $repository, $database, $root, $session, $apps, new FilenameParser(), $api, new E6aiService(),
        new class implements \Psr\Log\LoggerInterface {
            public function info(string $message, array $context = []): void {}
            public function error(string $message, array $context = []): void {}
        },
        $events,
    );

    $relative = '/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB/';
    $issue = [
        'file_id' => 1,
        'source' => 'e621',
        'reason' => FileIssueRepository::INVALID_FILENAME,
        'post_id' => null,
        'path' => '/other' . $relative . 'artist3d.jpg',
        'reported_at' => 100,
    ];
    $repository->issues[1] = $issue;
    $revision = FileIssueRepository::revision($issue);
    $file = new File(1, '/admin' . $relative . 'artist3d.jpg');
    $folder->files[1] = [$file];

    $apps->enabled = false;
    check($service->moveToTrash(1, $revision) === 'trash_disabled' && $trash->moves === [], 'Disabled trash bin prevents deletes');
    $apps->enabled = true;
    check($service->moveToTrash(1, str_repeat('0', 64)) === 'changed', 'Stale or forged selection cannot delete');

    $file->path = '/admin/files/other/artist3d.jpg';
    check($service->moveToTrash(1, $revision) === 'not_accessible_or_changed', 'Files outside source folders cannot be deleted');
    $file->path = '/admin' . $relative . 'renamed.jpg';
    check($service->moveToTrash(1, $revision) === 'not_accessible_or_changed', 'Renamed files cannot be deleted using an old issue');
    $file->path = '/admin' . $relative . 'artist3d.jpg';
    $file->deletable = false;
    check($service->moveToTrash(1, $revision) === 'not_permitted', 'Nextcloud delete permissions are enforced');
    $file->deletable = true;

    $events->allow = false;
    check($service->moveToTrash(1, $revision) === 'trash_unavailable' && $trash->moves === [], 'Nextcloud trash opt-out is respected');
    $events->allow = true;
    $trash->success = false;
    check($service->moveToTrash(1, $revision) === 'trash_unavailable' && isset($repository->issues[1]) && $database->unlinked === [], 'Failed trash move preserves issue and cache link');
    $trash->success = true;
    check($service->moveToTrash(1, $revision) === 'moved' && $trash->moves === [1] &&
        $database->unlinked === [1] && !isset($repository->issues[1]) && $file->locks === 0,
        'Shared file is moved via administrator mount; only its own issue and file link are removed');

    $issue['file_id'] = 2;
    $issue['reason'] = FileIssueRepository::NOT_FOUND;
    $issue['post_id'] = 5;
    $issue['path'] = '/other' . $relative . '5.jpg';
    $repository->issues[2] = $issue;
    $folder->files[2] = [new File(2, '/admin' . $relative . '5.jpg')];
    $revision = FileIssueRepository::revision($issue);

    $api->state = 'temporary';
    check($service->moveToTrash(2, $revision) === 'verification_failed' && $trash->moves === [1], 'Transient API error prevents deletion');
    $api->state = 'reachable';
    check($service->moveToTrash(2, $revision) === 'resolved' && !isset($repository->issues[2]) && $trash->moves === [1], 'Recovered post is kept');

    $repository->issues[2] = $issue;
    $api->state = 'not_found';
    check($service->moveToTrash(2, $revision) === 'moved' && $trash->moves === [1, 2], 'Confirmed HTTP 404 uses the Nextcloud trash backend');
}
