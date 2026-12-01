<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Contract\AccountProviderInterface;
use App\Auth\Contract\AuthenticatorInterface;
use App\Auth\Contract\PasskeyAuthenticatorInterface;
use App\Auth\Passkey\Base64Url;
use App\Auth\Passkey\PasskeyException;
use App\Auth\Passkey\PasskeySettings;
use App\Auth\Passkey\PasskeyStore;
use App\Auth\Passkey\PasskeyVerifierInterface;
use App\Http\Request;
use Throwable;

/** Passkey assertions for login, plus registration and credential management. */
final class PasskeyAuthenticator implements AuthenticatorInterface, PasskeyAuthenticatorInterface
{
    /** @param array<string, mixed> $config normalized "auth" settings without the auth_ prefix */
    public function __construct(
        private readonly AccountProviderInterface $accounts,
        private readonly PasskeyStore $store,
        private readonly PasskeyVerifierInterface $verifier,
        private readonly array $config,
    ) {
    }

    public function init(): void
    {
    }

    public function supports(array $request): bool
    {
        return isset($request['passkey']) && is_array($request['passkey']);
    }

    public function authenticate(array $request): ?string
    {
        $payload = $request['passkey'] ?? null;
        if (!is_array($payload)) {
            return null;
        }

        $settings = $payload['settings'] ?? null;
        $challenge = $payload['challenge'] ?? null;
        $rawId = Base64Url::decode((string) ($payload['rawId'] ?? ''));
        $clientDataJSON = Base64Url::decode((string) ($payload['clientDataJSON'] ?? ''));
        $authenticatorData = Base64Url::decode((string) ($payload['authenticatorData'] ?? ''));
        $signature = Base64Url::decode((string) ($payload['signature'] ?? ''));

        if (!$settings instanceof PasskeySettings
            || !is_string($challenge)
            || $rawId === null
            || $clientDataJSON === null
            || $authenticatorData === null
            || $signature === null
        ) {
            return null;
        }

        $credential = $this->store->find(Base64Url::encode($rawId));
        $account = is_array($credential) ? (string) ($credential['account'] ?? '') : null;
        if ($credential === null || $account === null || $account === '') {
            return null;
        }

        $expected = $payload['expected_account'] ?? null;
        if (is_string($expected) && $expected !== '' && $expected !== $account) {
            return null;
        }

        $stored = $this->accounts->getAccount($account);
        $hash = is_array($stored) ? ($stored['password'] ?? null) : null;
        if (!is_string($hash) || $hash === '' || $hash === '!') {
            return null;
        }

        $userHandle = $payload['userHandle'] ?? null;
        if (is_string($userHandle) && $userHandle !== '') {
            $binary = Base64Url::decode($userHandle);
            $expectedHandle = $this->store->handle($account);
            if ($binary === null || $expectedHandle === null || !hash_equals(Base64Url::decode($expectedHandle) ?? '', $binary)) {
                return null;
            }
        }

        try {
            $signCount = $this->verifier->verifyAuthentication(
                $settings,
                $challenge,
                $clientDataJSON,
                $authenticatorData,
                $signature,
                $credential,
            );
        } catch (Throwable $e) {
            error_log('[passkey] sign-in failed for "' . $account . '": ' . $e->getMessage());

            return null;
        }

        $this->store->touch($account, Base64Url::encode($rawId), $signCount, time());

        return $account;
    }

    public function settings(Request $request, string $rpName): ?PasskeySettings
    {
        return PasskeySettings::fromRequest($this->config, $request, $rpName);
    }

    public function hasAnyPasskeys(): bool
    {
        return $this->store->hasAnyCredentials();
    }

    public function hasPasskeys(string $accountId): bool
    {
        return $this->store->hasCredentials($accountId);
    }

    public function maxPasskeys(): int
    {
        return PasskeyStore::MAX_PER_ACCOUNT;
    }

    public function passkeyCredentials(string $accountId): array
    {
        return $this->store->credentials($accountId);
    }

    public function findPasskey(string $credentialId): ?array
    {
        return $this->store->find($credentialId);
    }

    public function handleForAccount(string $accountId): ?string
    {
        return $this->store->handle($accountId);
    }

    public function registrationOptions(PasskeySettings $settings, string $accountId, string $displayName): array
    {
        $handle = Base64Url::decode($this->store->ensureHandle($accountId));
        if ($handle === null) {
            throw new PasskeyException('could not create a passkey user handle');
        }

        $exclude = [];
        foreach ($this->store->credentialIds($accountId) as $id) {
            $binary = Base64Url::decode($id);
            if ($binary !== null) {
                $exclude[] = $binary;
            }
        }

        return $this->verifier->registrationOptions($settings, $handle, $accountId, $displayName, $exclude);
    }

    public function verifyRegistration(PasskeySettings $settings, string $challenge, string $clientDataJSON, string $attestationObject): array
    {
        return $this->verifier->verifyRegistration($settings, $challenge, $clientDataJSON, $attestationObject);
    }

    public function authenticationOptions(PasskeySettings $settings, array $allowCredentialIds): array
    {
        return $this->verifier->authenticationOptions($settings, $allowCredentialIds);
    }

    public function verifyAuthentication(PasskeySettings $settings, string $challenge, string $clientDataJSON, string $authenticatorData, string $signature, array $credential): int
    {
        return $this->verifier->verifyAuthentication($settings, $challenge, $clientDataJSON, $authenticatorData, $signature, $credential);
    }

    public function addPasskey(string $accountId, string $credentialId, array $credential): bool
    {
        return $this->store->add($accountId, $credentialId, $credential);
    }

    public function removePasskey(string $accountId, string $credentialId): bool
    {
        return $this->store->remove($accountId, $credentialId);
    }

    public function removePasskeys(string $accountId): void
    {
        $this->store->removeAccount($accountId);
    }

    public function touchPasskey(string $accountId, string $credentialId, int $signCount, int $time): void
    {
        $this->store->touch($accountId, $credentialId, $signCount, $time);
    }
}
