<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\Files\File;
use OCP\Files\IRootFolder;

class SourceFiles
{
    public function __construct(
        private IRootFolder $rootFolder,
        private FilenameParser $parser,
    ) {
    }

    /**
     * Resolve a file through a matching source mount. Stored-post jobs must
     * also match the current filename, since the file may have been renamed.
     */
    public function find(int $fileId, string $source, ?int $postId = null): ?File
    {
        foreach ($this->rootFolder->getById($fileId) as $file) {
            if (!$file instanceof File || $file->getId() !== $fileId ||
                SourcePaths::getSource($file->getPath()) !== $source) {
                continue;
            }

            if ($postId === null || $this->parser->extractPostId($file->getName()) === $postId) {
                return $file;
            }
        }

        return null;
    }
}
