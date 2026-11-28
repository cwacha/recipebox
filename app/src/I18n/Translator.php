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
    /** Keys used by public/assets/js. Kept explicit so the browser does not receive the whole language file. */
    private const JS_KEYS = [
        'common.cancel',
        'common.cancelled',
        'common.close',
        'common.delete',
        'common.failed',
        'common.hours_minutes_short',
        'common.hours_short',
        'common.minutes_short',
        'common.no_answer',
        'common.request_failed',
        'common.seconds_short',
        'common.untitled_recipe',
        'recipe.amount',
        'recipe.downloading_picture',
        'recipe.drag_to_reorder',
        'recipe.fix_fields',
        'recipe.ingredient',
        'recipe.recipe_created',
        'recipe.recipe_deleted',
        'recipe.recipe_updated',
        'recipe.remove',
        'recipe.save',
        'recipe.step_placeholder',
        'import.and_more',
        'import.cancelled',
        'import.connection_closed',
        'import.delete_all_confirm',
        'import.failed',
        'import.import',
        'import.imported.many',
        'import.imported.one',
        'import.importing',
        'import.invalid_json',
        'import.recipe',
        'import.selected_archive',
        'import.url.fetch',
        'import.url.finished',
        'import.url_required',
        'import.url.working',
        'recipe.keep_screen_on',
        'recipe.screen_stays_on',
        'recipe.wake_lock_failed',
        'recipe.wake_lock_not_allowed',
    ];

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

    /**
     * Strings used by the JavaScript files. Scripts share the common, recipe and import
     * themes with the templates; there are no separate js.* keys.
     *
     * @return array<string, string>
     */
    public function jsStrings(): array
    {
        $strings = [];
        foreach (self::JS_KEYS as $key) {
            if (isset($this->values[$key])) {
                $strings[$key] = $this->values[$key];
            }
        }

        return $strings;
    }
}
