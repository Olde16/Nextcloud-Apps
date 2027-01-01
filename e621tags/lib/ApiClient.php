<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ApiClient
{
    private const USER_AGENT = 'Nextcloud-e621Tags/2.1.0';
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
        // Keep the historic "e6ai" source ID for existing cached posts and jobs.
        $url = match ($source) {
            'e621' => 'https://e621.net/posts/' . $postId . '.json',
            'e6ai' => 'https://floofgens.net/posts.json',
            default => throw new RuntimeException('Unsupported API source.'),
        };

        $label = $source === 'e6ai' ? 'Floofgens' : 'e621';
        $query = $source === 'e6ai'
            ? ['tags' => 'id:' . $postId . ' status:any', 'limit' => 1]
            : ['mode' => 'extended'];

        if ($postId <= 0) {
            throw new RuntimeException('Invalid post ID.');
        }

        if ($username === '' || $token === '') {
            throw new RuntimeException($label . ' credentials are not configured.');
        }

        $client = $this->clientService->newClient();

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->rateLimiter->wait($source);

            try {
                $response = $client->get(
                    $url,
                    [
                        'auth' => [$username, $token],
                        'query' => $query,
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
                    $label . ' request failed (' . get_class($e) . ').'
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
                        'e621Tags: ' . $label . ' returned HTTP ' . $status .
                        ' for post ' . $postId . ', retrying'
                    );
                    continue;
                }
            }

            if ($status !== 200) {
                $message = $label . ' returned HTTP ' . $status . ' for post ' . $postId . '.';

                if ($status === 404) {
                    throw new PostNotFoundException($message);
                }

                if ($source === 'e6ai' && in_array($status, [401, 403], true)) {
                    $message .= ' Check the Floofgens account and API key.';
                }

                throw new RuntimeException($message);
            }

            $data = json_decode($response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            // e621's extended API returns a bare post; older servers wrap it in "post".
            $post = $source === 'e6ai'
                ? $this->getFloofgensPost($data)
                : (is_array($data) ? ($data['post'] ?? $data) : null);

            if (!is_array($post)) {
                throw new RuntimeException($label . ' returned no single post object for post ' . $postId . '.');
            }

            $id = $post['id'] ?? null;

            if ((!is_int($id) && !is_string($id)) || (string)$id !== (string)$postId) {
                throw new RuntimeException($label . ' returned a missing or mismatched ID for post ' . $postId . '.');
            }

            if (!$this->hasGroupedTags($post['tags'] ?? null)) {
                throw new RuntimeException($label . ' returned missing or malformed tag groups for post ' . $postId . '.');
            }

            $this->rateLimiter->success($source);

            return $post;
        }

        throw new RuntimeException($label . ' request failed after retries.');
    }

    /**
     * Floofgens' documented search returns posts; accept either a bare list
     * or the legacy Booru "posts" envelope. An exact-ID search must return one.
     */
    private function getFloofgensPost(mixed $data): ?array
    {
        if (!is_array($data)) {
            return null;
        }

        $posts = $data['posts'] ?? $data;

        if (!is_array($posts) || !array_is_list($posts) || count($posts) !== 1) {
            return null;
        }

        return is_array($posts[0]) ? $posts[0] : null;
    }

    /**
     * The database requires named tag groups, not the flat tag list of e621's
     * basic API. Reject malformed groups before saving or replacing stored tags.
     */
    private function hasGroupedTags(mixed $tags): bool
    {
        if (!is_array($tags) || array_is_list($tags)) {
            return false;
        }

        foreach ($tags as $group => $values) {
            if (!is_string($group) || !is_array($values) || !array_is_list($values)) {
                return false;
            }

            foreach ($values as $tag) {
                if (!is_string($tag)) {
                    return false;
                }
            }
        }

        return true;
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
