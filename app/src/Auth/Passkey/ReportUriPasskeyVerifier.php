<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

use ReportUri\Passkeys\Binary\ByteBuffer;
use ReportUri\Passkeys\WebAuthn;
use ReportUri\Passkeys\WebAuthnException;

/**
 * Thin wrapper around report-uri/passkeys-php. The library rejects unknown formats, checks the RP ID hash,
 * the origin and the signature, and refuses replayed signature counters. This wrapper adds the strict
 * base64url handling and the exact origin comparison the application's configuration promises.
 */
final class ReportUriPasskeyVerifier implements PasskeyVerifierInterface
{
    private const TIMEOUT_SECONDS = 60;

    public function registrationOptions(
        PasskeySettings $settings,
        string $userHandle,
        string $accountId,
        string $displayName,
        array $excludeCredentialIds,
    ): array {
        $server = $this->server($settings);
        $args = $server->getCreateArgs(
            $userHandle,
            $accountId,
            $displayName,
            self::TIMEOUT_SECONDS,
            'required', // client-side discoverable credential: a passkey without a username
            'required', // user verification (biometrics, PIN, ...)
            null,
            $excludeCredentialIds,
        );

        return [
            'options' => $this->toArray($args),
            'challenge' => Base64Url::encode($server->getChallenge()->getBinaryString()),
        ];
    }

    public function verifyRegistration(
        PasskeySettings $settings,
        string $challenge,
        string $clientDataJSON,
        string $attestationObject,
    ): array {
        $this->assertClientData($settings, $challenge, $clientDataJSON, 'webauthn.create');

        try {
            $data = $this->server($settings)->processCreate(
                $clientDataJSON,
                $attestationObject,
                $this->challengeBinary($challenge),
                true,
            );
        } catch (WebAuthnException $e) {
            throw new PasskeyException('registration failed: ' . $e->getMessage(), 0, $e);
        }

        $credentialId = $data->credentialId ?? null;
        if ($credentialId instanceof ByteBuffer) {
            $credentialId = $credentialId->getBinaryString();
        }
        $publicKey = $data->credentialPublicKey ?? null;
        if (!is_string($credentialId) || $credentialId === '' || !is_string($publicKey) || $publicKey === '') {
            throw new PasskeyException('registration did not return a credential');
        }

        return [
            'credentialId' => Base64Url::encode($credentialId),
            'publicKey' => $publicKey,
            'signCount' => max(0, (int) ($data->signatureCounter ?? 0)),
            'aaguid' => is_string($data->AAGUID ?? null) ? Base64Url::encode($data->AAGUID) : '',
            'backupEligible' => (bool) ($data->isBackupEligible ?? false),
            'backedUp' => (bool) ($data->isBackedUp ?? false),
        ];
    }

    public function authenticationOptions(PasskeySettings $settings, array $allowCredentialIds): array
    {
        $server = $this->server($settings);
        $args = $server->getGetArgs(
            $allowCredentialIds,
            self::TIMEOUT_SECONDS,
            true,
            true,
            true,
            true,
            true,
            true, // user verification required
        );

        return [
            'options' => $this->toArray($args),
            'challenge' => Base64Url::encode($server->getChallenge()->getBinaryString()),
        ];
    }

    public function verifyAuthentication(
        PasskeySettings $settings,
        string $challenge,
        string $clientDataJSON,
        string $authenticatorData,
        string $signature,
        array $credential,
    ): int {
        $this->assertClientData($settings, $challenge, $clientDataJSON, 'webauthn.get');

        $publicKey = $credential['publicKey'] ?? null;
        if (!is_string($publicKey) || $publicKey === '') {
            throw new PasskeyException('credential has no public key');
        }

        try {
            $server = $this->server($settings);
            $server->processGet(
                $clientDataJSON,
                $authenticatorData,
                $signature,
                $publicKey,
                $this->challengeBinary($challenge),
                max(0, (int) ($credential['signCount'] ?? 0)),
                true,
            );
        } catch (WebAuthnException $e) {
            throw new PasskeyException('authentication failed: ' . $e->getMessage(), 0, $e);
        }

        $counter = $server->getSignatureCounter();

        return $counter === null ? max(0, (int) ($credential['signCount'] ?? 0)) : $counter;
    }

    private function server(PasskeySettings $settings): WebAuthn
    {
        ByteBuffer::$useBase64UrlEncoding = true;

        return new WebAuthn($settings->rpName, $settings->rpId, true);
    }

    private function challengeBinary(string $challenge): string
    {
        return Base64Url::decode($challenge) ?? throw new PasskeyException('invalid challenge');
    }

    private function assertClientData(PasskeySettings $settings, string $challenge, string $clientDataJSON, string $type): void
    {
        $clientData = json_decode($clientDataJSON, true);
        if (!is_array($clientData)) {
            throw new PasskeyException('invalid client data');
        }

        if (($clientData['type'] ?? null) !== $type) {
            throw new PasskeyException('unexpected ceremony type');
        }

        $sentChallenge = $clientData['challenge'] ?? null;
        $expected = Base64Url::decode($challenge);
        if (!is_string($sentChallenge) || $expected === null || !hash_equals($expected, Base64Url::decode($sentChallenge) ?? '')) {
            throw new PasskeyException('challenge mismatch');
        }

        if (($clientData['origin'] ?? null) !== $settings->origin) {
            $origin = $clientData['origin'] ?? null;
            if (!is_string($origin) || $this->normalizeOrigin($origin) !== $settings->origin) {
                throw new PasskeyException('origin mismatch');
            }
        }

        if (($clientData['crossOrigin'] ?? false) === true) {
            throw new PasskeyException('cross-origin ceremony refused');
        }

        if (is_array($clientData['tokenBinding'] ?? null) && ($clientData['tokenBinding']['status'] ?? null) === 'present') {
            throw new PasskeyException('token binding is not supported');
        }
    }

    /** @return array<string, mixed> the options object as plain arrays for the JSON response */
    private function toArray(object $args): array
    {
        $decoded = json_decode((string) json_encode($args, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    /** Browsers send lower-case hosts and omit default ports; compare against the same normalised form. */
    private function normalizeOrigin(string $origin): string
    {
        $parts = parse_url($origin);
        if (!is_array($parts)) {
            return '';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($scheme === '' || $host === '') {
            return '';
        }

        $normalized = $scheme . '://' . $host;
        if ($port !== null && !(($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80))) {
            $normalized .= ':' . $port;
        }

        return $normalized;
    }
}
