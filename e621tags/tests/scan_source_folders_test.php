<?php

declare(strict_types=1);

namespace OCP {
    interface IUser { public function getUID(): string; }
    interface IUserManager { public function callForAllUsers(callable $callback): void; }
    class Server {
        public static array $services = [];
        public static function get(string $class): object { return self::$services[$class]; }
    }
}
namespace OCP\AppFramework\Utility {
    interface ITimeFactory {}
}
namespace OCP\BackgroundJob {
    interface IJobList { public function has(string $class, array $arguments): bool; }
    class TimedJob {
        public const TIME_SENSITIVE = 1;
        public function __construct(\OCP\AppFramework\Utility\ITimeFactory $time) {}
        protected function setInterval(int $interval): void {}
        protected function setAllowParallelRuns(bool $allow): void {}
        protected function setTimeSensitivity(int $sensitivity): void {}
    }
}
namespace OCP\Files {
    interface IRootFolder { public function getUserFolder(string $uid): Folder; }
    class NotFoundException extends \RuntimeException {}
    class File {
        public function __construct(private int $id, private string $path) {}
        public function getId(): int { return $this->id; }
        public function getName(): string { return basename($this->path); }
        public function getPath(): string { return $this->path; }
    }
    class Folder {
        public function __construct(private array $children) {}
        public function get(string $path): object { return $this->children[$path] ?? throw new NotFoundException(); }
        public function getDirectoryListing(): array { return array_values($this->children); }
    }
}
namespace Psr\Log {
    interface LoggerInterface {
        public function info(string $message): void;
        public function warning(string $message): void;
    }
}
namespace OCA\E621Tags {
    class Config {
        public function getBatchSize(): int { return 30; }
        public function isE621Enabled(): bool { return true; }
        public function isE6aiEnabled(): bool { return true; }
        public function isSourceEnabled(string $source): bool { return true; }
    }
    class FileTagService {
        public array $checked = [];
        public function getUnprocessedFileIds(array $ids): array {
            $this->checked = array_merge($this->checked, $ids);
            return array_values(array_diff($ids, [11, 12, 14]));
        }
    }
    class FileIssueService {
        public array $reported = [];
        public function reportInvalidFilename(\OCP\Files\File $file): void { $this->reported[] = $file->getId(); }
    }
    class Queue {
        public function __construct(private object $jobList) {}
        public function addSourceFile(string $source, int $id): bool {
            if ($this->jobList->has($source, ['fileId' => $id])) {
                return false;
            }
            $this->jobList->queued[] = $id;
            return true;
        }
    }
}

namespace {
    require_once __DIR__ . '/../lib/SourcePaths.php';
    require_once __DIR__ . '/../lib/FilenameParser.php';
    require_once __DIR__ . '/../lib/ScanSourceFolders.php';

    use OCA\E621Tags\Config;
    use OCA\E621Tags\FilenameParser;
    use OCA\E621Tags\FileIssueService;
    use OCA\E621Tags\FileTagService;
    use OCA\E621Tags\Queue;
    use OCA\E621Tags\ScanSourceFolders;
    use OCA\E621Tags\SourcePaths;
    use OCP\AppFramework\Utility\ITimeFactory;
    use OCP\BackgroundJob\IJobList;
    use OCP\Files\File;
    use OCP\Files\Folder;
    use OCP\Files\IRootFolder;
    use OCP\IUser;
    use OCP\IUserManager;
    use OCP\Server;
    use Psr\Log\LoggerInterface;

    function check(bool $condition, string $test): void {
        if (!$condition) {
            throw new RuntimeException('FAIL: ' . $test);
        }
        echo "[PASS] {$test}\n";
    }

    $jobList = new class implements IJobList {
        public array $queued = [];
        public function has(string $class, array $arguments): bool {
            return in_array($arguments['fileId'], $this->queued, true);
        }
    };
    $tags = new FileTagService();
    $issues = new FileIssueService();

    Server::$services = [
        ITimeFactory::class => new class implements ITimeFactory {},
        LoggerInterface::class => new class implements LoggerInterface {
            public function info(string $message): void {}
            public function warning(string $message): void { throw new RuntimeException($message); }
        },
        IRootFolder::class => new class implements IRootFolder {
            public function getUserFolder(string $uid): Folder {
                $source = '/' . $uid . '/files' . SourcePaths::E621;
                $ai = '/' . $uid . '/files' . SourcePaths::E6AI;

                return new Folder([
                    SourcePaths::E621 => new Folder([
                        new File(11, $source . '/123456.jpg'),
                        new File(12, $source . '/artist3d.jpg'),
                        new File(13, $source . '/456789.jpg'),
                        ...($uid === 'bob' ? [new File(16, $source . '/987654.jpg')] : []),
                    ]),
                    SourcePaths::E6AI => new Folder([
                        new File(14, $ai . '/character_name-3.png'),
                        new File(15, $ai . '/artwork.png'),
                    ]),
                ]);
            }
        },
        IUserManager::class => new class implements IUserManager {
            public function callForAllUsers(callable $callback): void {
                foreach (['alice', 'bob'] as $uid) {
                    $user = new class($uid) implements IUser {
                        public function __construct(private string $uid) {}
                        public function getUID(): string { return $this->uid; }
                    };
                    if (!$callback($user)) {
                        break;
                    }
                }
            }
        },
        IJobList::class => $jobList,
        Config::class => new Config(),
        FileTagService::class => $tags,
        FileIssueService::class => $issues,
        Queue::class => new Queue($jobList),
        FilenameParser::class => new FilenameParser(),
    ];

    $job = new class extends ScanSourceFolders {
        public function execute(): void { $this->run(null); }
    };
    $job->execute();

    check($issues->reported === [12, 14, 15], 'Invalid filenames are reported regardless of their processed marker and once per shared file');
    check($jobList->queued === [13, 16], 'Only valid unprocessed files are queued');
    check(array_intersect([12, 14, 15], $tags->checked) === [], 'Rejected files need no marker database lookup');
    check($tags->checked === [11, 13, 16], 'Shared files are checked once but later mounts can expose additional files');

    $job->execute();
    check($issues->reported === [12, 14, 15, 12, 14, 15], 'A new scan detects issues again; persistent deduplication belongs to the issue repository');
}
