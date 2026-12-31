<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class E621Service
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
            'e621',
            $postId,
            $this->config->getUsername(),
            $this->config->getToken(),
        );
    }
}
