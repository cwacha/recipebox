<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

/** Strict, unpadded base64url as used by WebAuthn and the browser APIs. */
final class Base64Url
{
    public static function encode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /** @return string|null null when the value is not valid base64url */
    public static function decode(string $value): ?string
    {
        if ($value === '' || strlen($value) > 16384 || preg_match('/^[A-Za-z0-9_-]+$/D', $value) !== 1) {
            return null;
        }

        $remainder = strlen($value) % 4;
        if ($remainder === 1) {
            return null;
        }

        $base64 = strtr($value, '-_', '+/');
        if ($remainder !== 0) {
            $base64 .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($base64, true);

        return $decoded === false ? null : $decoded;
    }
}
