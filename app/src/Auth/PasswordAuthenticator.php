<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Contract\AccountProviderInterface;
use App\Auth\Contract\AuthenticatorInterface;
use App\Auth\Contract\PasswordManagementInterface;
use App\Auth\Exception\ValidationFailed;
use App\I18n\Translator;

/** Username/password authentication for the login form and HTTP Basic, plus password hashing helpers. */
final class PasswordAuthenticator implements AuthenticatorInterface, PasswordManagementInterface
{
    /** Verified against for unknown accounts so that timing does not reveal which accounts exist. */
    private const DUMMY_HASH = '$2y$12$T.LkSvG5K6d0RYiI6JKf1eFc/bQpOGhm6aF6N5VcBhbyUh8yFAAvm';
    private const MAX_PASSWORD_BYTES = 72; // bcrypt ignores everything after 72 bytes
    private const DEFAULT_ADMIN = 'admin';
    private const DEFAULT_PASSWORD = 'admin';

    public function __construct(
        private readonly AccountProviderInterface $accounts,
        private readonly int $minPasswordLength = 8,
        private readonly ?int $hashCost = null,
        private readonly ?Translator $translator = null,
    ) {
    }

    public function init(): void
    {
    }

    public function supports(array $request): bool
    {
        return isset($request['basic_user'])
            || isset($request['basic_password'])
            || isset($request['login_user'])
            || isset($request['login_password']);
    }

    public function authenticate(array $request): ?string
    {
        $accounts = [];

        if (isset($request['basic_user']) || isset($request['basic_password'])) {
            $accounts[] = $this->checkCredentials($request['basic_user'] ?? null, $request['basic_password'] ?? null);
        }
        if (isset($request['login_user']) || isset($request['login_password'])) {
            $accounts[] = $this->checkCredentials($request['login_user'] ?? null, $request['login_password'] ?? null);
        }

        if ($accounts === []) {
            return null;
        }

        // anything missing, wrong or contradicting another source fails closed
        $first = $accounts[0];
        foreach ($accounts as $account) {
            if ($account === null || $account !== $first) {
                return null;
            }
        }

        return $first;
    }

    public function hashPassword(string $password): string
    {
        if ($password === '!' || password_get_info($password)['algo'] !== null) {
            return $password; // "!" disables the account, anything that already is a hash is kept as it is
        }
        if (mb_strlen($password) < $this->minPasswordLength) {
            throw new ValidationFailed(['password' => $this->t('auth.password_required', ['count' => $this->minPasswordLength], sprintf('The password needs at least %d characters.', $this->minPasswordLength))]);
        }
        if (strlen($password) > self::MAX_PASSWORD_BYTES) {
            throw new ValidationFailed(['password' => $this->t('auth.password_too_long', ['count' => self::MAX_PASSWORD_BYTES], sprintf('The password can be at most %d bytes long.', self::MAX_PASSWORD_BYTES))]);
        }

        return password_hash($password, PASSWORD_DEFAULT, $this->hashOptions());
    }

    public function verifyPassword(string $accountId, string $password): bool
    {
        $id = $this->accounts->normalizeId($accountId);

        return $id !== null && $this->checkPassword($id, $password);
    }

    public function canSignIn(string $accountId): bool
    {
        $account = $this->accounts->getAccount($accountId);
        $hash = is_array($account) ? ($account['password'] ?? null) : null;

        return is_string($hash) && $this->canSignInHash($hash);
    }

    public function passwordVersion(string $accountId): ?string
    {
        $hash = $this->accounts->getAccount($accountId)['password'] ?? null;

        return is_string($hash) ? substr(hash('sha256', $hash), 0, 16) : null;
    }

    public function usesDefaultPassword(string $accountId): bool
    {
        $hash = $this->accounts->getAccount($accountId)['password'] ?? null;

        return $accountId === self::DEFAULT_ADMIN && is_string($hash) && $this->canSignInHash($hash)
            && password_verify(self::DEFAULT_PASSWORD, $hash);
    }

    private function checkCredentials(mixed $user, mixed $password): ?string
    {
        if (!is_string($user) || !is_string($password) || $user === '' || $password === ''
            || strlen($user) > 256 || strlen($password) > 1024 || preg_match('/[\x00-\x1f]/', $user) === 1
        ) {
            return null;
        }

        $id = $this->accounts->normalizeId($user);

        return $id !== null && $this->checkPassword($id, $password) ? $id : null;
    }

    private function checkPassword(string $accountId, string $password): bool
    {
        $account = $this->accounts->getAccount($accountId);
        $hash = is_array($account) ? ($account['password'] ?? null) : null;

        if (!is_string($hash) || !$this->canSignInHash($hash)) {
            password_verify($password, self::DUMMY_HASH);

            return false;
        }
        if (!password_verify($password, $hash)) {
            return false;
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT, $this->hashOptions())) {
            try {
                $this->accounts->setAccount($accountId, ['password' => password_hash($password, PASSWORD_DEFAULT, $this->hashOptions())]);
                $this->accounts->saveAccounts();
            } catch (\Throwable $e) {
                error_log('[auth] could not upgrade a password hash: ' . $e->getMessage());
            }
        }

        return true;
    }

    private function canSignInHash(string $hash): bool
    {
        return $hash !== '' && $hash !== '!';
    }

    /** @return array<string, int> */
    private function hashOptions(): array
    {
        return $this->hashCost === null ? [] : ['cost' => $this->hashCost];
    }

    /** @param array<string, scalar|null> $params */
    private function t(string $key, array $params = [], ?string $fallback = null): string
    {
        return $this->translator?->t($key, $params, $fallback) ?? ($fallback ?? $key);
    }
}
