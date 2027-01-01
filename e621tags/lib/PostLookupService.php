<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class PostLookupService
{
    public function __construct(
        private E621Service $e621Service,
        private E6aiService $e6aiService,
    ) {
    }

    /** @return array<string, mixed> */
    public function getPost(string $source, int $postId): array
    {
        return match ($source) {
            'e621' => $this->e621Service->getPost($postId),
            'e6ai' => $this->e6aiService->getPost($postId),
            default => throw new \RuntimeException('Unsupported API source.'),
        };
    }
}
