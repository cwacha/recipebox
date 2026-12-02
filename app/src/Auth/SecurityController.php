<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Contract\AccountProviderInterface;
use App\Auth\Contract\AuthenticatorInterface;
use App\Auth\Contract\AuthorizerInterface;
use App\Auth\Contract\PasskeyAuthenticatorInterface;
use App\Auth\Contract\PasswordManagementInterface;
use App\Auth\Contract\PersistentLoginInterface;
use App\Auth\Exception\LockoutPrevented;
use App\Auth\Exception\ProtectedAccount;
use App\Auth\Exception\ValidationFailed;

/**
 * The application-facing facade: authenticates requests, answers permission checks and combines account data
 * with role and permission data. Accounts come from one provider, authentication from several authenticators,
 * authorization from one authorizer.
 */
final class SecurityController
{
    /** What an account needs to be able to run the administration. */
    private const ADMIN_PERMISSIONS = ['/admin/account/edit', '/admin/role/edit', 'account_edit', 'role_edit'];

    /** Accounts the application depends on and that can therefore never be deleted. */
    private const PROTECTED_ACCOUNTS = ['admin', 'guest'];

    /** @param list<AuthenticatorInterface> $authenticators */
    public function __construct(
        private readonly AccountProviderInterface $accounts,
        private readonly array $authenticators,
        private readonly AuthorizerInterface $authorizer,
        private readonly bool $authenticationEnabled,
        private readonly ?LoginThrottle $throttle = null,
    ) {
    }

    public function init(): void
    {
        $this->accounts->init();
        foreach ($this->authenticators as $authenticator) {
            $authenticator->init();
        }
        $this->authorizer->init();
    }

    public function isEnabled(): bool
    {
        return $this->authenticationEnabled;
    }

    /** @param array<string, mixed> $request see AuthenticatorInterface::authenticate() */
    public function authenticate(array $request): ?string
    {
        $supported = 0;
        $matches = [];

        foreach ($this->authenticators as $authenticator) {
            if (!$authenticator->supports($request)) {
                continue;
            }

            ++$supported;
            $account = $authenticator->authenticate($request);
            if ($account === null) {
                return null; // a presented credential failed: fail closed
            }
            $matches[$account] = true;
        }

        if ($supported === 0) {
            return null;
        }

        return count($matches) === 1 ? (string) array_key_first($matches) : null;
    }

    public function authorize(?string $accountId, ?string $permission): bool
    {
        return $this->authorizer->authorize($accountId, $permission);
    }

    public function hasPermission(?string $accountId, ?string $permission): bool
    {
        return !$this->authenticationEnabled
            || $this->authorize($accountId, $permission);
    }

    /** @return array<string, mixed>|null account data including 'roles' and 'permissions' */
    public function getAccount(string $accountId): ?array
    {
        $account = $this->accounts->getAccount($accountId);
        if ($account === null) {
            return null;
        }

        $account['roles'] = $this->authorizer->getRoles($accountId);
        $account['permissions'] = $this->authorizer->getPermissions($accountId);

        return $account;
    }

    /** Like getAccount() but without the password hash, safe to hand to templates. */
    public function getPublicAccount(string $accountId): ?array
    {
        $account = $this->getAccount($accountId);
        if ($account === null) {
            return null;
        }
        $account['can_sign_in'] = $this->canSignIn($accountId);
        unset($account['password']);

        return $account;
    }

    /** @return array<string, array<string, mixed>> */
    public function getAccounts(): array
    {
        $accounts = [];
        foreach (array_keys($this->accounts->getAccounts()) as $id) {
            $accounts[(string) $id] = $this->getPublicAccount((string) $id);
        }

        return $accounts;
    }

    /** Whether the account is built in and must always exist. */
    public function isProtectedAccount(string $accountId): bool
    {
        $id = $this->accounts->normalizeId($accountId);

        return $id !== null && in_array($id, self::PROTECTED_ACCOUNTS, true);
    }

    /** Whether the account exists and has a usable password (the password "!" means it never can). */
    public function canSignIn(string $accountId): bool
    {
        $manager = $this->passwordManager();
        if ($manager !== null) {
            return $manager->canSignIn($accountId);
        }

        $hash = $this->accounts->getAccount($accountId)['password'] ?? null;

        return is_string($hash) && $hash !== '' && $hash !== '!';
    }

    /** A fingerprint that changes when the password changes; sessions use it to end after a password change. */
    public function passwordVersion(string $accountId): ?string
    {
        $manager = $this->passwordManager();
        if ($manager !== null) {
            return $manager->passwordVersion($accountId);
        }

        $hash = $this->accounts->getAccount($accountId)['password'] ?? null;

        return is_string($hash) ? substr(hash('sha256', $hash), 0, 16) : null;
    }

    public function verifyPassword(string $accountId, string $password): bool
    {
        return $this->passwordManager()?->verifyPassword($accountId, $password) ?? false;
    }

    /** True while the shipped administrator still has the shipped password. */
    public function usesDefaultPassword(string $accountId): bool
    {
        return $this->passwordManager()?->usesDefaultPassword($accountId) ?? false;
    }

    public function passkeyAuthenticator(): ?PasskeyAuthenticatorInterface
    {
        foreach ($this->authenticators as $authenticator) {
            if ($authenticator instanceof PasskeyAuthenticatorInterface) {
                return $authenticator;
            }
        }

        return null;
    }

    /**
     * Creates or updates an account and replaces its roles.
     *
     * @param array<string, mixed> $data fullname, email and optionally password
     * @param list<string>         $roles
     */
    public function saveAccount(string $accountId, array $data, array $roles): void
    {
        if (isset($data['password'])) {
            $passwordManager = $this->passwordManager();
            if ($passwordManager === null) {
                throw new ValidationFailed(['password' => 'Password authentication is not available.']);
            }
            $data['password'] = $passwordManager->hashPassword((string) $data['password']);
        }

        $this->guarded(function () use ($accountId, $data, $roles): void {
            $this->accounts->setAccount($accountId, $data);
            $this->authorizer->setRoles($accountId, $roles);
        }, accounts: true, access: true);

        if (isset($data['password'])) {
            $this->revokeTokens($accountId);
            $this->throttle?->clearAccount($accountId);
            $this->removePasskeys($accountId);
        }
    }

    public function changePassword(string $accountId, string $password, bool $revokePasskeys = false): void
    {
        $passwordManager = $this->passwordManager();
        if ($passwordManager === null) {
            throw new ValidationFailed(['password' => 'Password authentication is not available.']);
        }

        $hash = $passwordManager->hashPassword($password);
        $this->guarded(fn () => $this->accounts->setAccount($accountId, ['password' => $hash]), accounts: true);
        $this->revokeTokens($accountId);
        $this->throttle?->clearAccount($accountId);
        if ($revokePasskeys) {
            $this->removePasskeys($accountId);
        }
    }

    public function deleteAccount(string $accountId): void
    {
        if ($this->isProtectedAccount($accountId)) {
            throw new ProtectedAccount($accountId);
        }

        $this->guarded(function () use ($accountId): void {
            $this->accounts->setAccount($accountId, null);
            $this->authorizer->setRoles($accountId, null);
        }, accounts: true, access: true);
        $this->revokeTokens($accountId);
        $this->removePasskeys($accountId);
    }

    /** @return array<string, list<string>> role ID => permissions */
    public function getRoleDefinitions(): array
    {
        return $this->authorizer->getRoles();
    }

    /** @return list<string> every permission that any role mentions */
    public function knownPermissions(): array
    {
        return $this->authorizer->getRoles()[AuthorizerDefault::ALL_ROLE] ?? [];
    }

    /** @param list<string> $permissions */
    public function saveRole(string $roleId, array $permissions): void
    {
        $this->guarded(fn () => $this->authorizer->setRolePermissions($roleId, $permissions), roles: true);
    }

    public function deleteRole(string $roleId): void
    {
        $this->guarded(fn () => $this->authorizer->setRolePermissions($roleId, null), roles: true, access: true);
    }

    /** @return list<string> IDs of the accounts that have the role */
    public function accountsWithRole(string $roleId): array
    {
        $ids = [];
        foreach (array_keys($this->accounts->getAccounts()) as $id) {
            if (in_array($roleId, $this->authorizer->getRoles((string) $id), true)) {
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }

    public function issueToken(string $accountId, int $ttlSeconds): ?string
    {
        return $this->persistentLogin()?->issueToken($accountId, $ttlSeconds);
    }

    public function revokeToken(string $token): void
    {
        $this->persistentLogin()?->revokeToken($token);
    }

    public function revokeTokens(string $accountId): void
    {
        $this->persistentLogin()?->revokeTokens($accountId);
    }

    private function passwordManager(): ?PasswordManagementInterface
    {
        foreach ($this->authenticators as $authenticator) {
            if ($authenticator instanceof PasswordManagementInterface) {
                return $authenticator;
            }
        }

        return null;
    }

    private function persistentLogin(): ?PersistentLoginInterface
    {
        foreach ($this->authenticators as $authenticator) {
            if ($authenticator instanceof PersistentLoginInterface) {
                return $authenticator;
            }
        }

        return null;
    }

    private function removePasskeys(string $accountId): void
    {
        foreach ($this->authenticators as $authenticator) {
            if ($authenticator instanceof PasskeyAuthenticatorInterface) {
                $authenticator->removePasskeys($accountId);
            }
        }
    }

    /**
     * Applies a change in memory, refuses it if nobody could administer the application afterwards (and
     * forgets it), otherwise persists it.
     */
    private function guarded(callable $change, bool $accounts = false, bool $roles = false, bool $access = false): void
    {
        try {
            $change();
            if ($this->authenticationEnabled && !$this->someoneCanAdminister()) {
                throw new LockoutPrevented();
            }
        } catch (\Throwable $e) {
            $this->init(); // drop the unsaved change

            throw $e;
        }

        if ($roles) {
            $this->authorizer->saveRoles();
        }
        if ($accounts) {
            $this->accounts->saveAccounts();
        }
        if ($access) {
            $this->authorizer->saveAccess();
        }
    }

    private function someoneCanAdminister(): bool
    {
        foreach (array_keys($this->accounts->getAccounts()) as $id) {
            $id = (string) $id;
            if (!$this->canSignIn($id)) {
                continue;
            }
            $permissions = $this->authorizer->getPermissions($id);
            if (in_array(AuthorizerDefault::WILDCARD, $permissions, true) || array_diff(self::ADMIN_PERMISSIONS, $permissions) === []) {
                return true;
            }
        }

        return false;
    }
}
