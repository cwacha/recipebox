<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Describes how every setting in defaults/config.php is edited in the administration.
 *
 * The first element of an entry is the control type; the optional "_..." keys refine it:
 *
 *     'storage' => ['multichoice', '_choices' => ['json' => 'json', 'sqlite' => 'sqlite'],
 *                   '_choice_labels' => ['json' => 'JSON file', 'sqlite' => 'SQLite database']],
 *     'auth_enabled' => ['onoff'],
 *     'llm_prompt' => ['textarea', '_placeholder' => 'Turn this page into a recipe: {html}'],
 *     'base_url' => ['string', '_nullable' => true, '_allow_empty' => true],
 *
 * Settings that are not listed here still work: their control is inferred from the type of the
 * shipped default (bool = on/off, int = number, everything else = text). This keeps the generated
 * configuration page working when a new setting is added to defaults/config.php.
 *
 * String and textarea entries should set "_placeholder": it is shown in the empty field as an
 * example of the expected value (the password control has its own hint). Integer entries use their
 * default value as the placeholder. A string without "_allow_empty" falls back to its shipped
 * default when it is cleared.
 */
final class ConfigSchema
{
    /** Groups of settings by key prefix; the empty prefix is the general group. */
    public const GROUPS = [
        '' => ['General', 'bi-gear'],
        'import_' => ['Import settings', 'bi-shield-check'],
        'auth_' => ['Authentication and access control', 'bi-shield-lock'],
        'llm_' => ['Import from a URL (AI)', 'bi-stars'],
    ];

    /** Control type and presentation hints for the shipped settings. */
    public const META = [
        'app_title' => [
            'string',
            '_label' => 'Site title',
            '_description' => 'Shown in the navigation bar, page titles and browser tabs. Leave empty to use the default, "Recipe Box".',
            '_placeholder' => 'Recipe Box',
        ],
        'language' => [
            'multichoice',
            '_label' => 'Language',
            '_description' => 'The language of the application. Every language in the translator appears here.',
        ],
        'base_url' => [
            'string', '_nullable' => true, '_allow_empty' => true,
            '_label' => 'Base URL',
            '_description' => 'URL prefix under which public/ is served. Leave it automatic unless a reverse proxy strips the prefix.',
            '_placeholder' => 'Detected automatically',
        ],
        'storage' => [
            'multichoice',
            '_choices' => ['json' => 'json', 'sqlite' => 'sqlite'],
            '_choice_labels' => ['json' => 'JSON file', 'sqlite' => 'SQLite database'],
            '_label' => 'Storage backend',
            '_description' => 'Where recipes are stored. SQLite needs the pdo_sqlite extension. Switching does not copy existing recipes; use "php bin/migrate" first.',
        ],
        'json_file' => [
            'string',
            '_label' => 'JSON file name',
            '_description' => 'A bare file name inside var/state/. The directory is added automatically.',
            '_placeholder' => 'recipes.json',
        ],
        'import_allow_private_hosts' => [
            'onoff',
            '_label' => 'Allow private network hosts',
            '_description' => 'Permit image and page downloads from localhost and private addresses. Only enable this on a trusted network.',
        ],
        'import_max_json_bytes' => [
            'int', '_min' => 0,
            '_label' => 'Maximum JSON import size (bytes)',
            '_description' => 'Largest JSON body or recipes.json file in a ZIP that may be imported. 0 disables the limit.',
        ],
        'import_max_archive_bytes' => [
            'int', '_min' => 0,
            '_label' => 'Maximum ZIP upload size (bytes)',
            '_description' => 'Largest ZIP archive that may be uploaded. 0 disables the limit.',
        ],
        'import_max_total_image_bytes' => [
            'int', '_min' => 0,
            '_label' => 'Maximum picture bytes per import (bytes)',
            '_description' => 'Total picture bytes one import may download or write. Pictures beyond it are skipped with a warning. 0 disables the limit.',
        ],
        'llm_endpoint' => [
            'string', '_allow_empty' => true,
            '_label' => 'LLM endpoint',
            '_description' => 'OpenAI-compatible chat completions URL. When empty, import from URL will be hidden.',
            '_placeholder' => 'https://api.openai.com/v1/chat/completions',
        ],
        'llm_api_key' => [
            'password',
            '_label' => 'LLM API key',
            '_description' => 'Sent as "Authorization: Bearer ..." to the endpoint. It never reaches the browser.',
        ],
        'llm_model' => [
            'string', '_allow_empty' => true,
            '_label' => 'LLM model',
            '_description' => 'Model name sent to the endpoint, for example gpt-4o-mini.',
            '_placeholder' => 'gpt-4o-mini',
        ],
        'llm_prompt' => [
            'textarea',
            '_label' => 'LLM prompt',
            '_description' => '{html} is replaced with the page source and {url} with the address. Without {html} the HTML is appended. If the page cannot be downloaded, the URL is inserted at {html}.',
            '_placeholder' => 'Turn this web page into a recipe. Make no mistakes! Page source: {html}',
        ],
        'llm_timeout' => [
            'int', '_min' => 1,
            '_label' => 'LLM timeout (seconds)',
        ],
        'sqlite_file' => [
            'string',
            '_label' => 'SQLite file name',
            '_description' => 'A bare file name inside var/state/. The directory is added automatically.',
            '_placeholder' => 'recipes.sqlite',
        ],
        'auth_enabled' => [
            'onoff',
            '_label' => 'Authentication enabled',
            '_description' => 'Turn the login off only on a trusted machine: everybody may then do everything, including the administration.',
        ],
        'auth_guest_enabled' => [
            'onoff',
            '_label' => 'Allow guests',
            '_description' => 'Visitors who are not signed in browse recipes as the built-in "guest" account (read only). Turn off to require signing in.',
        ],
        'auth_session_name' => [
            'string',
            '_label' => 'Session cookie name',
            '_placeholder' => 'recipebox_session',
        ],
        'auth_remember_cookie' => [
            'string',
            '_label' => 'Remember-me cookie name',
            '_placeholder' => 'recipebox_remember',
        ],
        'auth_remember_days' => [
            'int', '_min' => 1,
            '_label' => 'Remember-me duration (days)',
        ],
        'auth_cookie_samesite' => [
            'multichoice', '_choices' => ['Lax' => 'Lax', 'Strict' => 'Strict'],
            '_label' => 'SameSite policy',
        ],
        'auth_cookie_secure' => [
            'multichoice',
            '_choices' => ['auto' => 'auto', 'true' => true, 'false' => false],
            '_choice_labels' => ['auto' => 'Automatic', 'true' => 'Always', 'false' => 'Never'],
            '_label' => 'Secure cookie',
            '_description' => 'Automatic sends the cookie only over HTTPS. Always and Never force the setting.',
        ],
        'auth_min_password_length' => [
            'int', '_min' => 1,
            '_label' => 'Minimum password length',
        ],
        'auth_max_login_attempts' => [
            'int', '_min' => 1,
            '_label' => 'Maximum sign-in attempts',
            '_description' => 'Failed attempts per account and address before that combination is locked.',
        ],
        'auth_lockout_seconds' => [
            'int', '_min' => 0,
            '_label' => 'Lockout duration (seconds)',
        ],
        'auth_passkeys_enabled' => [
            'onoff',
            '_label' => 'Passkeys enabled',
            '_description' => 'Let accounts register passkeys and sign in with them. Needs HTTPS, or plain HTTP on localhost.',
        ],
        'auth_passkey_rp_id' => [
            'string', '_allow_empty' => true,
            '_label' => 'Passkey relying party ID',
            '_description' => 'The domain the passkey belongs to. Empty = take it from the request. Set it when a proxy terminates TLS or the public host differs from the one PHP sees.',
            '_placeholder' => 'recipes.example.com',
        ],
        'auth_passkey_origin' => [
            'string', '_allow_empty' => true,
            '_label' => 'Passkey origin',
            '_description' => 'The exact public origin, for example https://recipes.example.com. Empty = take it from the request. Must match the address in the browser.',
            '_placeholder' => 'https://recipes.example.com',
        ],
    ];

    /**
     * Returns the control information for one setting. Unknown settings fall back to a control
     * derived from the type of their default, so new defaults need no change here.
     *
     * @return array{
     *     type: string,
     *     choices: list<array{key: string, label: string, value: mixed}>,
     *     nullable: bool,
     *     allow_empty: bool,
     *     min: ?int,
     *     max: ?int,
     *     label: string,
     *     description: string,
     *     placeholder: string
     * }
     */
    /** @param array<string, string> $languageChoices code => label for the language setting */
    public static function describe(string $key, mixed $default, array $languageChoices = []): array
    {
        $meta = self::META[$key] ?? [];
        if ($key === 'language' && $languageChoices !== []) {
            $meta['_choices'] = array_combine(array_keys($languageChoices), array_keys($languageChoices));
            $meta['_choice_labels'] = $languageChoices;
        }
        $type = (string) ($meta[0] ?? self::infer($default));
        $choices = [];

        if ($type === 'multichoice') {
            $labels = (array) ($meta['_choice_labels'] ?? []);
            foreach ((array) ($meta['_choices'] ?? []) as $choiceKey => $choiceValue) {
                $choiceKey = is_int($choiceKey) ? (string) $choiceValue : (string) $choiceKey;
                $choices[] = [
                    'key' => $choiceKey,
                    'label' => (string) ($labels[$choiceKey] ?? $choiceKey),
                    'value' => $choiceValue,
                ];
            }
        }

        return [
            'type' => $type,
            'choices' => $choices,
            'nullable' => (bool) ($meta['_nullable'] ?? ($default === null)),
            'allow_empty' => (bool) ($meta['_allow_empty'] ?? false),
            'min' => isset($meta['_min']) ? (int) $meta['_min'] : null,
            'max' => isset($meta['_max']) ? (int) $meta['_max'] : null,
            'label' => (string) ($meta['_label'] ?? ucfirst(str_replace('_', ' ', $key))),
            'description' => (string) ($meta['_description'] ?? ''),
            'placeholder' => (string) ($meta['_placeholder'] ?? (is_int($default) ? (string) $default : '')),
        ];
    }

    /**
     * Orders the given settings into the groups shown on the configuration page.
     *
     * @param  list<string> $keys
     * @return list<array{prefix: string, label: string, icon: string, keys: list<string>}>
     */
    public static function groups(array $keys): array
    {
        $groups = [];
        foreach (self::GROUPS as $prefix => [$label, $icon]) {
            $groups[$prefix] = ['prefix' => $prefix, 'label' => $label, 'icon' => $icon, 'keys' => []];
        }

        foreach ($keys as $key) {
            $key = (string) $key;
            $prefix = self::groupFor($key);
            if (!isset($groups[$prefix])) {
                $groups[$prefix] = ['prefix' => $prefix, 'label' => self::groupLabel($prefix), 'icon' => 'bi-gear', 'keys' => []];
            }
            $groups[$prefix]['keys'][] = $key;
        }

        return array_values(array_filter($groups, static fn (array $group): bool => $group['keys'] !== []));
    }

    /** The group prefix for a setting: a known prefix or the general group. */
    public static function groupFor(string $key): string
    {
        foreach (array_keys(self::GROUPS) as $prefix) {
            if ($prefix !== '' && str_starts_with($key, $prefix)) {
                return $prefix;
            }
        }

        return '';
    }

    /** A readable label for a group that is not listed in GROUPS. */
    public static function groupLabel(string $prefix): string
    {
        $name = trim($prefix, '_');

        return $name === '' ? 'General' : ucfirst(str_replace('_', ' ', $name)) . ' settings';
    }

    /** The control for a setting without an explicit entry, derived from its default value. */
    private static function infer(mixed $default): string
    {
        return match (true) {
            is_bool($default) => 'onoff',
            is_int($default) => 'int',
            is_array($default) => 'textarea',
            default => 'string',
        };
    }
}
