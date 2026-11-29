<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

use App\Http\Session;

/** The one-time challenge of the ceremony currently in progress, kept in the visitor's session. */
final class PasskeyChallenge
{
    private const TTL = 300;
    public const REGISTER = 'register';
    public const LOGIN = 'login';

    public static function put(Session $session, string $type, string $challenge, ?string $accountId = null): void
    {
        $session->set(self::key($type), [
            'challenge' => $challenge,
            'account' => $accountId,
            'expires' => time() + self::TTL,
        ]);
    }

    /** @return array{challenge: string, account: ?string}|null removed even when it has expired */
    public static function take(Session $session, string $type): ?array
    {
        $value = $session->get(self::key($type));
        $session->remove(self::key($type));

        if (!is_array($value)
            || !is_string($value['challenge'] ?? null)
            || (int) ($value['expires'] ?? 0) < time()
        ) {
            return null;
        }

        return [
            'challenge' => $value['challenge'],
            'account' => is_string($value['account'] ?? null) ? $value['account'] : null,
        ];
    }

    private static function key(string $type): string
    {
        return 'passkey_challenge_' . $type;
    }
}
