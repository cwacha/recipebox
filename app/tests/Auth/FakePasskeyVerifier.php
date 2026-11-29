<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Auth\Passkey\Base64Url;
use App\Auth\Passkey\PasskeyException;
use App\Auth\Passkey\PasskeySettings;
use App\Auth\Passkey\PasskeyVerifierInterface;

/** Stands in for the WebAuthn library in HTTP tests; the crypto is tested by the library and manually. */
final class FakePasskeyVerifier implements PasskeyVerifierInterface
{
    public bool $failAuthentication = false;
    public ?string $fixedCredentialId = null;
    public int $registrations = 0;
    public int $signCount = 0;

    public function registrationOptions(
        PasskeySettings $settings,
        string $userHandle,
        string $accountId,
        string $displayName,
        array $excludeCredentialIds,
    ): array {
        $challenge = Base64Url::encode(random_bytes(16));

        return [
            'challenge' => $challenge,
            'options' => [
                'publicKey' => [
                    'challenge' => $challenge,
                    'rp' => ['name' => $settings->rpName, 'id' => $settings->rpId],
                    'user' => [
                        'id' => Base64Url::encode($userHandle),
                        'name' => $accountId,
                        'displayName' => $displayName,
                    ],
                    'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7]],
                    'excludeCredentials' => array_map(
                        static fn (string $id): array => ['type' => 'public-key', 'id' => Base64Url::encode($id)],
                        $excludeCredentialIds,
                    ),
                ],
            ],
        ];
    }

    public function verifyRegistration(
        PasskeySettings $settings,
        string $challenge,
        string $clientDataJSON,
        string $attestationObject,
    ): array {
        $id = $this->fixedCredentialId ?? ('registered-' . ++$this->registrations);

        return [
            'credentialId' => Base64Url::encode($id),
            'publicKey' => "-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----\n",
            'signCount' => 0,
            'aaguid' => '00000000-0000-0000-0000-000000000000',
            'backupEligible' => true,
            'backedUp' => false,
        ];
    }

    public function authenticationOptions(PasskeySettings $settings, array $allowCredentialIds): array
    {
        $challenge = Base64Url::encode(random_bytes(16));
        $publicKey = [
            'challenge' => $challenge,
            'rpId' => $settings->rpId,
            'userVerification' => 'required',
        ];
        if ($allowCredentialIds !== []) {
            $publicKey['allowCredentials'] = array_map(
                static fn (string $id): array => ['type' => 'public-key', 'id' => Base64Url::encode($id)],
                $allowCredentialIds,
            );
        }

        return ['challenge' => $challenge, 'options' => ['publicKey' => $publicKey]];
    }

    public function verifyAuthentication(
        PasskeySettings $settings,
        string $challenge,
        string $clientDataJSON,
        string $authenticatorData,
        string $signature,
        array $credential,
    ): int {
        if ($this->failAuthentication) {
            throw new PasskeyException('test failure');
        }

        return ++$this->signCount;
    }
}
