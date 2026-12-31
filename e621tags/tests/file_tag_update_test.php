<?php

declare(strict_types=1);

namespace OCP {
    interface IConfig
    {
        public function getAppValue(string $app, string $key, string $default): string;
    }
}

namespace {
    require_once __DIR__ . '/../lib/Config.php';
    require_once __DIR__ . '/../lib/TagSelection.php';

    use OCA\E621Tags\Config;
    use OCA\E621Tags\TagSelection;

    class TestConfig implements \OCP\IConfig
    {
        public array $values = [];

        public function getAppValue(string $app, string $key, string $default): string
        {
            return $this->values[$key] ?? $default;
        }
    }

    function expectTags(array $actual, array $expected, string $name): void
    {
        if ($actual !== $expected) {
            echo "[FAIL] {$name}\n";
            echo 'Expected: ' . var_export($expected, true) . "\n";
            echo 'Actual: ' . var_export($actual, true) . "\n";
            exit(1);
        }

        echo "[PASS] {$name}\n";
    }

    $settings = new TestConfig();
    $selection = new TagSelection(new Config($settings));

    expectTags($selection->select('e621', [
        'general' => ['blue_eyes', 'tail', 'tail'],
        'artist' => ['test_artist'],
        'meta' => ['test_meta'],
        'unknown' => ['must_not_be_included'],
    ], 'q'), ['blue_eyes', 'tail', 'test_artist', 'test_meta', 'rating:questionable'], 'e621 tag selection');

    $settings->values['e621_meta'] = '0';
    $settings->values['e621_rating'] = '0';

    expectTags($selection->select('e621', [
        'general' => ['blue_eyes'],
        'meta' => ['test_meta'],
    ], 'q'), ['blue_eyes'], 'Configuration filtering');

    expectTags($selection->select('e6ai', [
        'general' => ['ai_general'],
        'director' => ['test_director'],
        'artist' => ['test_director', 'alternate_director'],
        'copyright' => ['test_copyright'],
        'franchise' => ['test_franchise'],
        'meta' => ['test_meta'],
    ], 's'), [
        'ai_general', 'test_director', 'alternate_director', 'test_copyright', 'test_franchise',
        'test_meta', 'rating:safe',
    ], 'e6AI franchise mapping');

    $settings->values['normal_tags_enabled'] = '0';

    expectTags($selection->select('e6ai', [
        'general' => ['must_not_be_included'],
    ], 's'), ['rating:safe'], 'Rating is independent of normal tags');

    expectTags($selection->select('e621', [
        'general' => ['old_tag'],
        'meta' => ['old_meta'],
        'unknown' => ['manual'],
    ], 'q', false), ['old_tag', 'old_meta', 'rating:questionable'], 'Old supported tags regardless of current settings');

    echo "Tag selection test: OK\n";
}
