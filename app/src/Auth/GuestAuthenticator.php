<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Contract\AccountProviderInterface;
use App\Auth\Contract\AuthenticatorInterface;

/** The fallback identity for visitors who are not signed in. */
final class GuestAuthenticator implements AuthenticatorInterface
{
    /** The one account that visitors act as; it cannot be deleted. */
    public const ACCOUNT_ID = 'guest';

    public function __construct(
        private readonly AccountProviderInterface $accounts,
        private readonly bool $enabled = false,
    ) {
    }

    public function init(): void
    {
    }

    public function supports(array $request): bool
    {
        if (($request['guest'] ?? false) !== true) {
            return false;
        }

        // Guest is a fallback, never an alternative credential next to a real one.
        foreach (['basic_user', 'basic_password', 'login_user', 'login_password', 'token', 'passkey'] as $key) {
            if (isset($request[$key])) {
                return false;
            }
        }

        return true;
    }

    public function authenticate(array $request): ?string
    {
        if (($request['guest'] ?? false) !== true || !$this->enabled) {
            return null;
        }

        $id = $this->accounts->normalizeId(self::ACCOUNT_ID);

        return $id !== null && $this->accounts->getAccount($id) !== null ? $id : null;
    }
}
