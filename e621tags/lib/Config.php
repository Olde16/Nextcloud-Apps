<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\IConfig;

class Config
{
    private const APP_ID = 'e621tags';

    public function __construct(
        private IConfig $config,
    ) {
    }

    public function getUsername(): string
    {
        return $this->getValue('e621_username');
    }

    public function getToken(): string
    {
        return $this->getValue('e621_token');
    }

    public function getE6aiUsername(): string
    {
        return $this->getValue('e6ai_username');
    }

    public function getE6aiToken(): string
    {
        return $this->getValue('e6ai_token');
    }

    public function isE621Enabled(): bool
    {
        return $this->isEnabled('e621_enabled');
    }

    public function isE6aiEnabled(): bool
    {
        return $this->isEnabled('e6ai_enabled');
    }

    public function isSourceEnabled(string $source): bool
    {
        return match ($source) {
            'e621' => $this->isE621Enabled(),
            'e6ai' => $this->isE6aiEnabled(),
            default => false,
        };
    }

    public function isNormalTagsEnabled(): bool
    {
        return $this->isEnabled('normal_tags_enabled');
    }

    public function isE621GeneralEnabled(): bool
    {
        return $this->isEnabled('e621_general');
    }

    public function isE621ArtistEnabled(): bool
    {
        return $this->isEnabled('e621_artist');
    }

    public function isE621CharacterEnabled(): bool
    {
        return $this->isEnabled('e621_character');
    }

    public function isE621CopyrightEnabled(): bool
    {
        return $this->isEnabled('e621_copyright');
    }

    public function isE621SpeciesEnabled(): bool
    {
        return $this->isEnabled('e621_species');
    }

    public function isE621InvalidEnabled(): bool
    {
        return $this->isEnabled('e621_invalid');
    }

    public function isE621LoreEnabled(): bool
    {
        return $this->isEnabled('e621_lore');
    }

    public function isE621MetaEnabled(): bool
    {
        return $this->isEnabled('e621_meta');
    }

    public function isE621RatingEnabled(): bool
    {
        return $this->isEnabled('e621_rating');
    }

    public function isE6aiGeneralEnabled(): bool
    {
        return $this->isEnabled('e6ai_general');
    }

    public function isE6aiDirectorEnabled(): bool
    {
        return $this->isEnabled('e6ai_director');
    }

    public function isE6aiCharacterEnabled(): bool
    {
        return $this->isEnabled('e6ai_character');
    }

    public function isE6aiCopyrightEnabled(): bool
    {
        return $this->isEnabled('e6ai_copyright');
    }

    public function isE6aiSpeciesEnabled(): bool
    {
        return $this->isEnabled('e6ai_species');
    }

    public function isE6aiInvalidEnabled(): bool
    {
        return $this->isEnabled('e6ai_invalid');
    }

    public function isE6aiLoreEnabled(): bool
    {
        return $this->isEnabled('e6ai_lore');
    }

    public function isE6aiMetaEnabled(): bool
    {
        return $this->isEnabled('e6ai_meta');
    }

    public function isE6aiRatingEnabled(): bool
    {
        return $this->isEnabled('e6ai_rating');
    }

    public function getBatchSize(): int
    {
        $batchSize = (int)$this->getValue('batch_size', '30');

        return max(1, min(100, $batchSize));
    }

    private function getValue(string $key, string $default = ''): string
    {
        return $this->config->getAppValue(self::APP_ID, $key, $default);
    }

    private function isEnabled(string $key): bool
    {
        return $this->getValue($key, '1') === '1';
    }
}
