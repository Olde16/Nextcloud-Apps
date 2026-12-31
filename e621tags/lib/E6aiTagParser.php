<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use RuntimeException;

class E6aiTagParser
{
    /**
     * @param array<string, mixed> $post
     * @return array<string, list<string>>
     */
    public function parse(array $post): array
    {
        if (
            !isset($post['tags']) ||
            !is_array($post['tags'])
        ) {
            throw new RuntimeException(
                'e6AI post does not contain tag data.'
            );
        }

        $tags = $post['tags'];

        return [
            'general' => $this->getTagGroups($tags, 'general'),
            'director' => $this->getTagGroups($tags, 'director', 'artist'),
            'character' => $this->getTagGroups($tags, 'character'),
            'copyright' => $this->getTagGroups($tags, 'franchise', 'copyright'),
            'species' => $this->getTagGroups($tags, 'species'),
            'invalid' => $this->getTagGroups($tags, 'invalid'),
            'lore' => $this->getTagGroups($tags, 'lore'),
            'meta' => $this->getTagGroups($tags, 'meta'),
        ];
    }

    public function parseRating(array $post): ?string
    {
        $rating = $post['rating'] ?? null;

        return match ($rating) {
            's' => 'rating:safe',
            'q' => 'rating:questionable',
            'e' => 'rating:explicit',
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $tags
     * @return list<string>
     */
    private function getTagGroups(array $tags, string ...$groups): array
    {
        $result = [];

        foreach ($groups as $group) {
            if (isset($tags[$group]) && is_array($tags[$group])) {
                $result = array_merge($result, array_filter($tags[$group], 'is_string'));
            }
        }

        return array_values(array_unique($result));
    }
}
