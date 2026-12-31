<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class E6aiService
{
    public function __construct(
        private ApiClient $apiClient,
        private Config $config,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getPost(int $postId): array
    {
        return $this->apiClient->getPost(
            'e6ai',
            $postId,
            $this->config->getE6aiUsername(),
            $this->config->getE6aiToken(),
        );
    }
}
