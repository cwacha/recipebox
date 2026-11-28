<?php

declare(strict_types=1);

namespace App\I18n;

/** A read-only summary of one language as shown in the translator and the configuration. */
final class Language
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $author,
        public readonly string $direction,
        public readonly int $translated,
        public readonly int $total,
        public readonly bool $shipped,
        public readonly bool $localOnly,
        public readonly int $localEdits,
    ) {
    }

    public function isCore(): bool
    {
        return $this->code === 'en';
    }

    public function hasLocalEdits(): bool
    {
        return $this->localEdits > 0;
    }

    /** Translations as a percentage of all strings. Missing strings fall back to English. */
    public function percent(): int
    {
        return $this->total === 0 ? 0 : (int) round($this->translated / $this->total * 100);
    }

    public function label(): string
    {
        return $this->name === '' ? $this->code : $this->name;
    }
}
