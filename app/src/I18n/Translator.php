<?php

declare(strict_types=1);

namespace App\I18n;

/**
 * Resolves translation keys for the current request.
 *
 * Values are resolved in this order: local target, shipped target, local base, shipped base,
 * ..., local English, shipped English. A missing or empty value therefore falls back to the
 * base language and finally to English. The object is mutable so that Application can switch
 * it to the language stored in the session without rebuilding the auth classes and services.
 */
final class Translator
{
    private string $code = LanguageRepository::CORE;
    /** @var array<string, string> */
    private array $values = [];
    /** @var array<string, string> */
    private array $meta = ['name' => '', 'author' => '', 'direction' => 'ltr'];

    public function __construct(
        private readonly LanguageRepository $languages,
        string $code = LanguageRepository::CORE,
    ) {
        $this->useLanguage($code);
    }

    public function useLanguage(string $code): void
    {
        $code = LanguageCode::normalize($code) ?? LanguageRepository::CORE;
        if (!$this->languages->exists($code)) {
            $code = LanguageRepository::CORE;
        }

        $values = [];
        foreach ($this->languages->chain($code) as $part) {
            foreach ($this->languages->strings($part) as $key => $value) {
                if (!array_key_exists($key, $values) && trim($value) !== '') {
                    $values[$key] = $value;
                }
            }
        }

        $this->code = $code;
        $this->values = $values;
        $this->meta = $this->languages->meta($code);
    }

    /**
     * Translates a key for the request's current locale, with optional interpolation parameters and fallback text.
     *
     * @param string $key The translation key to resolve.
     * @param array<string, scalar|null> $params Optional interpolation parameters keyed by placeholder name.
     * @param string|null $fallback Optional text to return when no translation is found.
     * @return string The translated text, the fallback text, or the key if no translation or fallback is available.
     */
    public function t(string $key, array $params = [], ?string $fallback = null): string
    {
        $value = $this->values[$key] ?? null;
        if ($value === null || trim($value) === '') {
            $value = $fallback ?? $key;
        }

        if ($params === []) {
            return $value;
        }

        $replace = [];
        foreach ($params as $name => $param) {
            $replace['{' . $name . '}'] = (string) $param;
        }

        return strtr($value, $replace);
    }

    public function has(string $key): bool
    {
        return isset($this->values[$key]) && trim($this->values[$key]) !== '';
    }

    public function code(): string
    {
        return $this->code;
    }

    public function direction(): string
    {
        return $this->meta['direction'] === 'rtl' ? 'rtl' : 'ltr';
    }

    public function name(): string
    {
        return $this->meta['name'] !== '' ? $this->meta['name'] : $this->code;
    }

    public function author(): string
    {
        return $this->meta['author'];
    }

    /** @return array<string, string> only the strings needed by the JavaScript files */
    public function jsStrings(): array
    {
        $strings = [];
        foreach ($this->values as $key => $value) {
            if (str_starts_with($key, 'js.')) {
                $strings[$key] = $value;
            }
        }

        return $strings;
    }
}
