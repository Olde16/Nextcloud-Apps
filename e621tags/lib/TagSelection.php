<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class TagSelection
{
    public function __construct(private Config $config)
    {
    }

    /**
     * Select tags using current settings, or all supported tags from an older
     * post when determining which automatically imported tags may be removed.
     *
     * @param array<string, list<string>> $tagGroups
     * @return list<string>
     */
    public function select(
        string $source,
        array $tagGroups,
        ?string $rating,
        bool $respectSettings = true,
    ): array {
        $allTags = [];

        if (!$respectSettings || $this->config->isNormalTagsEnabled()) {
            foreach ($tagGroups as $group => $tags) {
                if (!is_array($tags) || !$this->isNormalGroupEnabled($source, $group, $respectSettings)) {
                    continue;
                }

                foreach ($tags as $tag) {
                    if (is_string($tag) && trim($tag) !== '') {
                        $allTags[] = trim($tag);
                    }
                }
            }
        }

        $ratingEnabled = match ($source) {
            'e621' => !$respectSettings || $this->config->isE621RatingEnabled(),
            'e6ai' => !$respectSettings || $this->config->isE6aiRatingEnabled(),
            default => false,
        };

        if ($ratingEnabled) {
            $ratingTag = $this->parseStoredRating($rating);

            if ($ratingTag !== null) {
                $allTags[] = $ratingTag;
            }
        }

        return array_values(array_unique($allTags));
    }

    public function isSourceEnabled(
        string $source,
    ): bool {
        return match ($source) {
            'e621' => $this->config->isE621Enabled(),
            'e6ai' => $this->config->isE6aiEnabled(),
            default => false,
        };
    }

    private function isNormalGroupEnabled(
        string $source,
        string $group,
        bool $respectSettings,
    ): bool {
        if ($source === 'e621') {
            return match ($group) {
                'general' => !$respectSettings || $this->config->isE621GeneralEnabled(),
                'artist' => !$respectSettings || $this->config->isE621ArtistEnabled(),
                'character' => !$respectSettings || $this->config->isE621CharacterEnabled(),
                'copyright' => !$respectSettings || $this->config->isE621CopyrightEnabled(),
                'species' => !$respectSettings || $this->config->isE621SpeciesEnabled(),
                'invalid' => !$respectSettings || $this->config->isE621InvalidEnabled(),
                'lore' => !$respectSettings || $this->config->isE621LoreEnabled(),
                'meta' => !$respectSettings || $this->config->isE621MetaEnabled(),
                default => false,
            };
        }

        if ($source === 'e6ai') {
            return match ($group) {
                'general' => !$respectSettings || $this->config->isE6aiGeneralEnabled(),
                'director' => !$respectSettings || $this->config->isE6aiDirectorEnabled(),
                'character' => !$respectSettings || $this->config->isE6aiCharacterEnabled(),
                'copyright' => !$respectSettings || $this->config->isE6aiCopyrightEnabled(),
                'franchise' => !$respectSettings || $this->config->isE6aiCopyrightEnabled(),
                'species' => !$respectSettings || $this->config->isE6aiSpeciesEnabled(),
                'invalid' => !$respectSettings || $this->config->isE6aiInvalidEnabled(),
                'lore' => !$respectSettings || $this->config->isE6aiLoreEnabled(),
                'meta' => !$respectSettings || $this->config->isE6aiMetaEnabled(),
                default => false,
            };
        }

        return false;
    }

    private function parseStoredRating(
        ?string $rating,
    ): ?string {
        return match ($rating) {
            's' => 'rating:safe',
            'q' => 'rating:questionable',
            'e' => 'rating:explicit',
            default => null,
        };
    }
}
