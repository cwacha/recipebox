<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

/**
 * The WebAuthn ceremonies, kept behind an interface so the HTTP layer and its tests do not depend on the
 * library. A successful verification returns data the store can persist; no secrets are involved.
 */
interface PasskeyVerifierInterface
{
    /**
     * @param  string       $userHandle          binary WebAuthn user ID
     * @param  list<string> $excludeCredentialIds binary credential IDs already registered
     * @return array{options: array<string, mixed>, challenge: string}
     */
    public function registrationOptions(
        PasskeySettings $settings,
        string $userHandle,
        string $accountId,
        string $displayName,
        array $excludeCredentialIds,
    ): array;

    /**
     * @param  string $challenge          base64url challenge from registrationOptions()
     * @param  string $clientDataJSON     binary
     * @param  string $attestationObject  binary
     * @return array{credentialId: string, publicKey: string, signCount: int, aaguid: string, backupEligible: bool, backedUp: bool}
     * @throws PasskeyException
     */
    public function verifyRegistration(
        PasskeySettings $settings,
        string $challenge,
        string $clientDataJSON,
        string $attestationObject,
    ): array;

    /**
     * @param  list<string> $allowCredentialIds binary credential IDs; empty for the discoverable/passkey flow
     * @return array{options: array<string, mixed>, challenge: string}
     */
    public function authenticationOptions(PasskeySettings $settings, array $allowCredentialIds): array;

    /**
     * @param  string              $challenge       base64url challenge from authenticationOptions()
     * @param  string              $clientDataJSON  binary
     * @param  string              $authenticatorData binary
     * @param  string              $signature       binary
     * @param  array<string, mixed> $credential     the stored credential
     * @return int the new signature counter; the stored value when the authenticator has no counter
     * @throws PasskeyException
     */
    public function verifyAuthentication(
        PasskeySettings $settings,
        string $challenge,
        string $clientDataJSON,
        string $authenticatorData,
        string $signature,
        array $credential,
    ): int;
}
