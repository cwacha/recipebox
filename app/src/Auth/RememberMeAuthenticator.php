<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Contract\AccountProviderInterface;
use App\Auth\Contract\AuthenticatorInterface;
use App\Auth\Contract\PersistentLoginInterface;

/** Authenticates the "keep me signed in" cookie and issues/revokes its one-time tokens. */
final class RememberMeAuthenticator implements AuthenticatorInterface, PersistentLoginInterface
{
    public function __construct(
        private readonly AccountProviderInterface $accounts,
        private readonly TokenStore $tokens,
    ) {
    }

    public function init(): void
    {
    }

    public function supports(array $request): bool
    {
        return isset($request['token']);
    }

    public function authenticate(array $request): ?string
    {
        $token = $request['token'] ?? null;
        if (!is_string($token)) {
            return null;
        }

        $id = $this->tokens->validate($token);
        $account = $id === null ? null : $this->accounts->getAccount($id);
        $hash = is_array($account) ? ($account['password'] ?? null) : null;

        return is_string($hash) && $hash !== '' && $hash !== '!' ? $id : null;
    }

    public function issueToken(string $accountId, int $ttlSeconds): string
    {
        return $this->tokens->issue($accountId, $ttlSeconds);
    }

    public function revokeToken(string $token): void
    {
        $this->tokens->revoke($token);
    }

    public function revokeTokens(string $accountId): void
    {
        $this->tokens->revokeAll($accountId);
    }
}
