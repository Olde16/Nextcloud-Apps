<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/SourcePaths.php';

use OCA\E621Tags\SourcePaths;

$root = '/test-user/files/Gemeinsame Daten/Furry/Artwork/Unsortiert/';

$cases = [
    'e621 file' => [$root . 'TWS_DB/123456.jpg', 'e621'],
    'e6AI file' => [$root . 'TWS_AI_DB/123456.jpg', 'e6ai'],
    'e621 nested file' => [$root . 'TWS_DB/subfolder/123456.jpg', 'e621'],
    'e6AI nested file' => [$root . 'TWS_AI_DB/subfolder/123456.jpg', 'e6ai'],
    'different folder' => [$root . 'sorted/123456.jpg', null],
    'outside configured root' => ['/test-user/files/TWS_DB/123456.jpg', null],
    'similar folder name' => [$root . 'TWS_DB_backup/123456.jpg', null],
    'similar e6AI folder name' => [$root . 'TWS_AI_DB_backup/123456.jpg', null],
    'nested source name outside root' => [$root . 'sorted/TWS_DB/123456.jpg', null],
    'different mount' => [str_replace('/files/', '/other/', $root) . 'TWS_DB/123456.jpg', null],
];

foreach ($cases as $name => [$path, $expected]) {
    $source = SourcePaths::getSource($path);

    if ($source !== $expected) {
        echo '[FAIL] ' . $name . ': expected ' .
            var_export($expected, true) . ', got ' .
            var_export($source, true) . "\n";

        exit(1);
    }

    echo '[PASS] ' . $name . "\n";
}

echo "Source paths test: OK\n";
