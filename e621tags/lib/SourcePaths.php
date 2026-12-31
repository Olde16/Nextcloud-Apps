<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class SourcePaths
{
    public const E621 =
        '/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_DB';

    public const E6AI =
        '/Gemeinsame Daten/Furry/Artwork/Unsortiert/TWS_AI_DB';

    public static function getSource(string $path): ?string
    {
        // Nextcloud node paths start with /<user>/files/.
        $parts = explode('/', $path, 4);

        if (
            count($parts) !== 4 ||
            $parts[0] !== '' ||
            $parts[1] === '' ||
            $parts[2] !== 'files'
        ) {
            return null;
        }

        $relativePath = '/' . $parts[3];

        return match (true) {
            str_starts_with($relativePath, self::E621 . '/') => 'e621',
            str_starts_with($relativePath, self::E6AI . '/') => 'e6ai',
            default => null,
        };
    }
}
