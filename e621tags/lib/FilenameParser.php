<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class FilenameParser
{
    public function extractPostId(string $filename): ?int
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);

        // Short IDs are valid in numeric filenames (including duplicate suffixes)
        // or with an explicit ID prefix. In descriptive filenames, ignore short
        // numbers in names, such as artist3d or a trailing -3.
        if (
            preg_match('/^(?:ID[ _-]?)?([0-9]{1,12})(?:[ _-]*\([0-9]+\)|[-_][0-9]{1,4})?$/i', $name, $matches) ||
            preg_match('/(?:^|[^0-9])([0-9]{5,12})(?=[^0-9]|$)/', $name, $matches)
        ) {
            $postId = (int)$matches[1];

            return $postId > 0 ? $postId : null;
        }

        return null;
    }
}
