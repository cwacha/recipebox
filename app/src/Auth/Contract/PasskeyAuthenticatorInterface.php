<?php

declare(strict_types=1);

namespace App\Auth\Contract;

use App\Auth\Passkey\PasskeySettings;
use App\Http\Request;

/** Passkey ceremonies and credential management; optionally implemented by an authenticator. */
interface PasskeyAuthenticatorInterface
{
    public function settings(Request $request, string $rpName): ?PasskeySettings;

    public function hasAnyPasskeys(): bool;

    public function hasPasskeys(string $accountId): bool;

    public function maxPasskeys(): int;

    /** @return array<string, mixed> credential ID => credential */
    public function passkeyCredentials(string $accountId): array;

    /** @return array<string, mixed>|null */
    public function findPasskey(string $credentialId): ?array;

    public function handleForAccount(string $accountId): ?string;

    /** @return array{options: array<string, mixed>, challenge: string} */
    public function registrationOptions(PasskeySettings $settings, string $accountId, string $displayName): array;

    /** @return array<string, mixed> */
    public function verifyRegistration(PasskeySettings $settings, string $challenge, string $clientDataJSON, string $attestationObject): array;

    /** @param list<string> $allowCredentialIds binary IDs @return array{options: array<string, mixed>, challenge: string} */
    public function authenticationOptions(PasskeySettings $settings, array $allowCredentialIds): array;

    public function verifyAuthentication(PasskeySettings $settings, string $challenge, string $clientDataJSON, string $authenticatorData, string $signature, array $credential): int;

    /** @param array<string, mixed> $credential */
    public function addPasskey(string $accountId, string $credentialId, array $credential): bool;

    public function removePasskey(string $accountId, string $credentialId): bool;

    public function removePasskeys(string $accountId): void;

    public function touchPasskey(string $accountId, string $credentialId, int $signCount, int $time): void;
}
