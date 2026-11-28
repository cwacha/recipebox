<?php

declare(strict_types=1);

namespace App\I18n;

/**
 * Canonical language codes.
 *
 * Codes are free-form locale slugs: ISO codes (de, pt-br), variants (de-ch, zh-hant-tw) and
 * invented languages (pirate, pirate-caribbean) are all allowed. Input is accepted with
 * underscores or uppercase letters and is normalised to a lowercase, hyphenated code so that
 * file and folder names are always predictable.
 */
final class LanguageCode
{
    /** Returns the canonical lowercase-hyphenated code, or null when the input is not usable as a code. */
    public static function normalize(string $code): ?string
    {
        $code = strtolower(trim(str_replace('_', '-', $code)));

        if (strlen($code) > 32 || preg_match('/^[a-z][a-z0-9]{0,15}(?:-[a-z0-9]{1,12}){0,3}$/', $code) !== 1) {
            return null;
        }

        return $code;
    }
}
