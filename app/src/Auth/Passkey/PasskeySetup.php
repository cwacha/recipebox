<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

use App\Http\Session;

/**
 * A short-lived permission to register a passkey without typing the password again. It is created only
 * immediately after a successful password sign-in, when the account has no passkey yet.
 */
final class PasskeySetup
{
    private const TTL = 300;
    private const KEY = 'passkey_setup_authorized';

    public static function authorize(Session $session, string $accountId): void
    {
        $session->set(self::KEY, [
            'account' => $accountId,
            'expires' => time() + self::TTL,
        ]);
    }

    public static function isAuthorized(Session $session, string $accountId): bool
    {
        $value = $session->get(self::KEY);

        return is_array($value)
            && ($value['account'] ?? null) === $accountId
            && (int) ($value['expires'] ?? 0) >= time();
    }

    public static function clear(Session $session): void
    {
        $session->remove(self::KEY);
    }
}
