<?php

declare(strict_types=1);

define('OC_CONSOLE', true);

require_once '/var/www/nextcloud/lib/base.php';

use OCA\E621Tags\E621Service;
use OCA\E621Tags\E621TagParser;
use OCP\Server;

$postId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($postId === false) {
    fwrite(STDERR, "Usage: php tests/e621_api_test.php <post-id>\n");
    exit(1);
}

$service = Server::get(E621Service::class);
$post = $service->getPost($postId);
$tagGroups = (new E621TagParser())->parse($post);

echo "Post {$postId}: " . count($tagGroups) . " tag groups, " .
    array_sum(array_map('count', $tagGroups)) . " tags\n";
