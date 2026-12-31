<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ApiClient
{
    private const USER_AGENT = 'Nextcloud-e621Tags/2.0.0';
    private const MAX_ATTEMPTS = 4;

    public function __construct(
        private IClientService $clientService,
        private ApiRateLimiter $rateLimiter,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getPost(
        string $source,
        int $postId,
        string $username,
        string $token,
    ): array {
        $baseUrl = match ($source) {
            'e621' => 'https://e621.net',
            'e6ai' => 'https://floofgens.net',
            default => throw new RuntimeException('Unsupported API source.'),
        };

        if ($postId <= 0) {
            throw new RuntimeException('Invalid post ID.');
        }

        if ($username === '' || $token === '') {
            throw new RuntimeException($source . ' credentials are not configured.');
        }

        $client = $this->clientService->newClient();

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->rateLimiter->wait($source);

            try {
                $response = $client->get(
                    $baseUrl . '/posts/' . $postId . '.json',
                    [
                        'auth' => [$username, $token],
                        'headers' => [
                            'Accept' => 'application/json',
                            'User-Agent' => self::USER_AGENT,
                        ],
                        'connect_timeout' => 5,
                        'timeout' => 15,
                        // Handle retryable status codes ourselves; never forward credentials
                        // to an unexpected redirect destination.
                        'http_errors' => false,
                        'allow_redirects' => false,
                    ]
                );
            } catch (\Exception $e) {
                // Transport exceptions can include request or response details.
                throw new RuntimeException(
                    $source . ' request failed (' . get_class($e) . ').'
                );
            }

            $status = $response->getStatusCode();

            if (in_array($status, [421, 429, 503], true)) {
                $this->rateLimiter->backoff(
                    $source,
                    $this->getRetryAfterSeconds($response->getHeader('Retry-After'))
                );

                if ($attempt < self::MAX_ATTEMPTS) {
                    $this->logger->warning(
                        'e621Tags: ' . $source . ' returned HTTP ' . $status .
                        ' for post ' . $postId . ', retrying'
                    );
                    continue;
                }
            }

            if ($status !== 200) {
                throw new RuntimeException($source . ' returned HTTP ' . $status . '.');
            }

            $data = json_decode($response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $post = $data['post'] ?? null;

            if (
                !is_array($post) ||
                !isset($post['tags']) ||
                !is_array($post['tags']) ||
                (!is_int($post['id'] ?? null) && !is_string($post['id'] ?? null)) ||
                (string)$post['id'] !== (string)$postId
            ) {
                throw new RuntimeException($source . ' returned invalid or mismatched post data.');
            }

            $this->rateLimiter->success($source);

            return $post;
        }

        throw new RuntimeException($source . ' request failed after retries.');
    }

    private function getRetryAfterSeconds(string $header): ?int
    {
        $header = trim($header);

        if ($header === '') {
            return null;
        }

        if (ctype_digit($header)) {
            return (int)$header;
        }

        $timestamp = strtotime($header);

        return $timestamp === false ? null : max(0, $timestamp - time());
    }
}
