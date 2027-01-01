<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCA\E621Tags\Db\ApiDataService;
use OCA\E621Tags\Db\FileIssueRepository;
use OCA\Files_Trashbin\Events\MoveToTrashEvent;
use OCA\Files_Trashbin\Trash\ITrashManager;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\Server;
use Psr\Log\LoggerInterface;

class IssueTrashService
{
    public function __construct(
        private FileIssueRepository $repository,
        private ApiDataService $apiDataService,
        private IRootFolder $rootFolder,
        private IUserSession $userSession,
        private IAppManager $appManager,
        private FilenameParser $parser,
        private E621Service $e621Service,
        private E6aiService $e6aiService,
        private LoggerInterface $logger,
        private IEventDispatcher $events,
    ) {
    }

    public function isTrashEnabled(): bool
    {
        $user = $this->userSession->getUser();

        return $user !== null && $this->appManager->isEnabledForUser('files_trashbin', $user);
    }

    /**
     * Only move an unchanged, explicitly selected issue through Nextcloud's
     * registered trash backend. Never fall back to permanent deletion.
     */
    public function moveToTrash(int $fileId, string $revision): string
    {
        if (!$this->isTrashEnabled()) {
            return 'trash_disabled';
        }

        $issue = $this->repository->find($fileId);

        if ($issue === null) {
            return 'gone';
        }

        if (!hash_equals(FileIssueRepository::revision($issue), $revision)) {
            return 'changed';
        }

        try {
            $file = $this->findFile($issue);

            if ($file === null) {
                return 'not_accessible_or_changed';
            }

            if (!$file->isDeletable()) {
                return 'not_permitted';
            }

            $postId = $this->parser->extractPostId($file->getName());

            if ($issue['reason'] === FileIssueRepository::INVALID_FILENAME) {
                if ($postId !== null) {
                    return 'changed';
                }
            } elseif ($issue['reason'] === FileIssueRepository::NOT_FOUND) {
                if ($postId === null || $postId !== (int)$issue['post_id']) {
                    return 'changed';
                }

                // A former 404 is not proof that the post is still unavailable.
                try {
                    match ($issue['source']) {
                        'e621' => $this->e621Service->getPost($postId),
                        'e6ai' => $this->e6aiService->getPost($postId),
                        default => throw new \RuntimeException('Unsupported source.'),
                    };
                    $this->repository->clearPostFailures($issue['source'], [$postId]);

                    return 'resolved';
                } catch (PostNotFoundException) {
                    // Confirmed 404. Other API failures never authorize deletion.
                } catch (\Throwable) {
                    return 'verification_failed';
                }

                // The recheck can take time, so resolve the original file again.
                $file = $this->findFile($issue);
                $current = $this->repository->find($fileId);

                if ($file === null || !$file->isDeletable() || $current === null ||
                    !hash_equals(FileIssueRepository::revision($current), $revision)) {
                    return 'changed';
                }
            } else {
                return 'changed';
            }

            if (!$this->moveFile($file)) {
                return 'trash_unavailable';
            }
        } catch (\Throwable $e) {
            $this->logger->error('e621Tags: trash move failed for file ' . $fileId, [
                'app' => 'e621tags',
                'exception' => $e,
            ]);

            return 'failed';
        }

        // Only clean up our own link and issue once Nextcloud confirms the move.
        try {
            $this->apiDataService->unlinkFile($fileId);
            $this->repository->remove($fileId);
        } catch (\Throwable $e) {
            $this->logger->error('e621Tags: file moved to trash but issue cleanup failed for file ' . $fileId, [
                'app' => 'e621tags',
                'exception' => $e,
            ]);

            return 'moved_cleanup_failed';
        }

        $this->logger->info('e621Tags: moved issue file ' . $fileId . ' to trash', ['app' => 'e621tags']);

        return 'moved';
    }

    private function moveFile(File $file): bool
    {
        // Respect Nextcloud's trash opt-out event and avoid in-progress uploads.
        if (strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION)) === 'part') {
            return false;
        }

        $event = new MoveToTrashEvent($file);
        $this->events->dispatchTyped($event);
        $this->events->dispatch('OCA\\Files_Trashbin::moveToTrash', $event);

        if (!$event->shouldMoveToTrashBin()) {
            return false;
        }

        $trashManager = Server::get(ITrashManager::class);
        $file->lock(ILockingProvider::LOCK_EXCLUSIVE);

        try {
            return $trashManager->moveToTrash($file->getStorage(), $file->getInternalPath());
        } finally {
            $file->unlock(ILockingProvider::LOCK_EXCLUSIVE);
        }
    }

    private function findFile(array $issue): ?File
    {
        $user = $this->userSession->getUser();

        if ($user === null) {
            return null;
        }

        // Resolve through the signed-in administrator's own mounts. Never
        // impersonate another user or accept a deletion path from the browser.
        $folder = $this->rootFolder->getUserFolder($user->getUID());
        $path = SourcePaths::getRelativePath($issue['path']);

        foreach ($folder->getById((int)$issue['file_id']) as $file) {
            if ($file instanceof File &&
                $file->getId() === (int)$issue['file_id'] &&
                SourcePaths::getSource($file->getPath()) === $issue['source'] &&
                SourcePaths::getRelativePath($file->getPath()) === $path) {
                return $file;
            }
        }

        return null;
    }
}
