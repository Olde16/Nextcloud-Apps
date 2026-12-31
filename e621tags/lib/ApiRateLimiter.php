<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use RuntimeException;

class ApiRateLimiter
{
    private const INITIAL_DELAY = 1.0;
    private const MAX_DELAY = 60.0;

    public function wait(string $api): void
    {
        $this->updateState($api, function (array $state): array {
            $now = microtime(true);
            $sleepSeconds = min(self::MAX_DELAY, max(0, $state['next_allowed'] - $now));

            if ($sleepSeconds > 0) {
                usleep((int)round($sleepSeconds * 1_000_000));
            }

            $state['next_allowed'] = microtime(true) + $state['delay'];

            return $state;
        });
    }

    public function success(string $api): void
    {
        $this->updateState($api, static function (array $state): array {
            $state['delay'] = max(self::INITIAL_DELAY, $state['delay'] / 2);

            return $state;
        });
    }

    public function backoff(string $api, ?int $retryAfterSeconds = null): void
    {
        $this->updateState($api, static function (array $state) use ($retryAfterSeconds): array {
            $state['delay'] = min(
                self::MAX_DELAY,
                max($state['delay'] * 2, (float)($retryAfterSeconds ?? 0), self::INITIAL_DELAY)
            );
            $state['next_allowed'] = microtime(true) + $state['delay'];

            return $state;
        });
    }

    private function updateState(string $api, callable $update): void
    {
        $handle = $this->openStateFile($api);

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Could not lock API rate limiter state.');
            }

            $state = $update($this->readState($handle));
            $data = json_encode($state, JSON_THROW_ON_ERROR);

            rewind($handle);

            if (
                !ftruncate($handle, 0) ||
                fwrite($handle, $data) !== strlen($data) ||
                !fflush($handle)
            ) {
                throw new RuntimeException('Could not save API rate limiter state.');
            }
        } finally {
            fclose($handle);
        }
    }

    private function openStateFile(string $api)
    {
        if (!preg_match('/^[a-z0-9_-]+$/D', $api)) {
            throw new RuntimeException('Invalid API rate limiter name.');
        }

        // Separate installations and avoid writable files directly in the shared temp folder.
        $owner = function_exists('posix_geteuid') ? (string)posix_geteuid() : 'default';
        $directory = sys_get_temp_dir() . '/e621tags-ratelimit-' . hash('sha256', __DIR__ . ':' . $owner);

        if (!is_dir($directory)) {
            @mkdir($directory, 0700);
        }

        clearstatcache(true, $directory);

        if (
            is_link($directory) ||
            !is_dir($directory) ||
            (fileperms($directory) & 0077) !== 0 ||
            (function_exists('posix_geteuid') && fileowner($directory) !== posix_geteuid())
        ) {
            throw new RuntimeException('API rate limiter directory is not private or accessible.');
        }

        $path = $directory . '/' . $api . '.json';

        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw new RuntimeException('Invalid API rate limiter state file.');
        }

        $handle = @fopen($path, 'c+');

        if ($handle === false) {
            throw new RuntimeException('Could not open API rate limiter state file.');
        }

        return $handle;
    }

    /**
     * @param resource $handle
     * @return array{delay: float, next_allowed: float}
     */
    private function readState($handle): array
    {
        rewind($handle);
        $contents = stream_get_contents($handle, 4096);
        $state = is_string($contents) ? json_decode($contents, true) : null;

        $delay = $state['delay'] ?? self::INITIAL_DELAY;
        $nextAllowed = $state['next_allowed'] ?? 0;

        return [
            'delay' => is_numeric($delay)
                ? max(self::INITIAL_DELAY, min(self::MAX_DELAY, (float)$delay))
                : self::INITIAL_DELAY,
            'next_allowed' => is_numeric($nextAllowed)
                ? min((float)$nextAllowed, microtime(true) + self::MAX_DELAY)
                : 0.0,
        ];
    }
}
