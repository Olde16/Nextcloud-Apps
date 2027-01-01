<?php

declare(strict_types=1);

namespace OCA\E621Tags\Controller;

use OCA\E621Tags\Db\FileIssueRepository;
use OCA\E621Tags\IssueTrashService;
use OCA\E621Tags\IssueRecheckService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

// Nextcloud's default controller middleware requires admin access and CSRF
// protection. Do not opt out for these endpoints.
class IssuesController extends Controller
{
    private const MAX_SELECTION = 5;

    public function __construct(
        IRequest $request,
        private FileIssueRepository $repository,
        private IssueTrashService $trashService,
        private IssueRecheckService $recheckService,
    ) {
        parent::__construct('e621tags', $request);
    }

    public function index(int $after = 0): JSONResponse
    {
        $rows = $this->repository->listAfter(max(0, $after));
        $items = [];

        foreach ($rows as $row) {
            $items[] = [
                'file_id' => (string)$row['file_id'],
                'source' => $row['source'],
                'reason' => $row['reason'],
                'post_id' => $row['post_id'] === null ? null : (string)$row['post_id'],
                'path' => $row['path'],
                'reported_at' => (int)$row['reported_at'],
                'revision' => FileIssueRepository::revision($row),
            ];
        }

        return new JSONResponse([
            'items' => $items,
            'next' => count($items) === FileIssueRepository::PAGE_SIZE ? end($items)['file_id'] : null,
            'trashEnabled' => $this->trashService->isTrashEnabled(),
        ]);
    }

    public function trash(array $selection): JSONResponse
    {
        if (!$this->trashService->isTrashEnabled()) {
            return new JSONResponse(['error' => 'The Nextcloud trash bin is disabled.'], Http::STATUS_FORBIDDEN);
        }

        return $this->processSelection($selection, $this->trashService->moveToTrash(...));
    }

    public function recheck(array $selection): JSONResponse
    {
        return $this->processSelection($selection, $this->recheckService->recheck(...));
    }

    private function processSelection(array $selection, callable $action): JSONResponse
    {
        if ($selection === [] || count($selection) > self::MAX_SELECTION) {
            return new JSONResponse(['error' => 'Invalid selection size.'], Http::STATUS_BAD_REQUEST);
        }

        // Validate the entire request before processing any selection.
        $items = [];

        foreach ($selection as $item) {
            $rawId = is_array($item) ? ($item['file_id'] ?? null) : null;
            $fileId = filter_var(
                is_int($rawId) || is_string($rawId) ? $rawId : null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]],
            );
            $revision = is_array($item) ? ($item['revision'] ?? null) : null;

            if ($fileId === false || !is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D', $revision) ||
                (isset($items[$fileId]) && $items[$fileId] !== $revision)) {
                return new JSONResponse(['error' => 'Invalid file selection.'], Http::STATUS_BAD_REQUEST);
            }

            $items[$fileId] = $revision;
        }

        $results = [];

        foreach ($items as $fileId => $revision) {
            $results[] = [
                'file_id' => (string)$fileId,
                'status' => $action($fileId, $revision),
            ];
        }

        return new JSONResponse(['results' => $results]);
    }
}
