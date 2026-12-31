<?php

declare(strict_types=1);

namespace Psr\Log {
    interface LoggerInterface
    {
        public function warning(string $message): void;
    }
}

namespace OCP\Http\Client {
    interface IClientService
    {
        public function newClient(): object;
    }
}

namespace OCA\E621Tags {
    // No HTTP requests or real waiting in this test.
    class ApiRateLimiter
    {
        public array $backoffs = [];
        public int $calls = 0;

        public function wait(string $source): void
        {
            $this->calls++;
        }

        public function success(string $source): void
        {
        }

        public function backoff(string $source, ?int $seconds): void
        {
            $this->backoffs[] = [$source, $seconds];
        }
    }
}

namespace {
    require_once __DIR__ . '/../lib/ApiClient.php';

    use OCA\E621Tags\ApiClient;
    use OCA\E621Tags\ApiRateLimiter;

    class TestLogger implements \Psr\Log\LoggerInterface
    {
        public function warning(string $message): void
        {
        }
    }

    class FakeHttp implements \OCP\Http\Client\IClientService
    {
        public array $requests = [];
        public array $responses = [];

        public function newClient(): object
        {
            return $this;
        }

        public function get(string $url, array $options): object
        {
            $this->requests[] = [$url, $options];
            return array_shift($this->responses);
        }
    }

    class FakeResponse
    {
        public function __construct(private int $status, private array $data = [], private string $retry = '')
        {
        }

        public function getStatusCode(): int
        {
            return $this->status;
        }

        public function getHeader(string $name): string
        {
            return $this->retry;
        }

        public function getBody(): string
        {
            return json_encode($this->data, JSON_THROW_ON_ERROR);
        }
    }

    function check(bool $condition, string $name): void
    {
        if (!$condition) {
            throw new RuntimeException('FAIL: ' . $name);
        }
        echo "[PASS] {$name}\n";
    }

    $http = new FakeHttp();
    $limiter = new ApiRateLimiter();
    $client = new ApiClient($http, $limiter, new TestLogger());

    $post = ['id' => 123, 'tags' => ['general' => ['sample']]];
    $http->responses = [new FakeResponse(429, [], '2'), new FakeResponse(200, ['post' => $post])];

    check($client->getPost('e621', 123, 'user', 'token') === $post, 'Retry returns the correct post');
    check($limiter->backoffs === [['e621', 2]] && $limiter->calls === 2, 'Retry-After reaches the limiter');
    check($http->requests[0][1]['http_errors'] === false && $http->requests[0][1]['allow_redirects'] === false, 'HTTP errors handled and redirects disabled');

    check($http->requests[0][0] === 'https://e621.net/posts/123.json', 'e621 still uses its single-post endpoint');

    $floofgensPost = [
        'id' => 123,
        'change_seq' => 42,
        'updated_at' => '2026-12-01T10:00:00Z',
        'rating' => 's',
        'tags' => ['director' => ['sample_director'], 'franchise' => ['sample_series']],
    ];

    $http->responses = [
        new FakeResponse(503, [], '2'),
        new FakeResponse(200, ['posts' => [$floofgensPost]]),
    ];
    check($client->getPost('e6ai', 123, 'user', 'token') === $floofgensPost, 'Floofgens wrapped search response and retry');
    check(end($limiter->backoffs) === ['e6ai', 2], 'Floofgens 503 triggers existing backoff');

    [$url, $options] = end($http->requests);
    check($url === 'https://floofgens.net/posts.json', 'Floofgens uses documented GET endpoint');
    check($options['query'] === ['tags' => 'id:123 status:any', 'limit' => 1], 'Floofgens requests only the exact post');
    check($options['auth'] === ['user', 'token'] && !isset($options['query']['api_key']), 'Floofgens credentials use Basic Auth');

    $http->responses = [new FakeResponse(200, [$floofgensPost])];
    check($client->getPost('e6ai', 123, 'user', 'token') === $floofgensPost, 'Floofgens bare list response');

    foreach ([
        'empty search result' => ['posts' => []],
        'wrong post ID' => ['posts' => [['id' => 124, 'tags' => []]]],
        'multiple posts' => ['posts' => [$floofgensPost, $floofgensPost]],
        'missing tags' => ['posts' => [['id' => 123]]],
    ] as $name => $response) {
        $http->responses = [new FakeResponse(200, $response)];

        try {
            $client->getPost('e6ai', 123, 'user', 'token');
        } catch (RuntimeException) {
            check(true, 'Floofgens rejects ' . $name);
            continue;
        }

        check(false, 'Floofgens rejects ' . $name);
    }

    foreach ([
        'wrong post ID' => new FakeResponse(200, ['post' => ['id' => 124, 'tags' => []]]),
        'missing tags' => new FakeResponse(200, ['post' => ['id' => 123]]),
        'redirect' => new FakeResponse(302),
    ] as $name => $response) {
        $http->responses = [$response];

        try {
            $client->getPost('e621', 123, 'user', 'token');
        } catch (RuntimeException) {
            check(true, 'Rejected ' . $name);
            continue;
        }

        check(false, 'Rejected ' . $name);
    }

    echo "API client test: OK\n";
}
