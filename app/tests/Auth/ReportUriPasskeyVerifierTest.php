<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Auth\Passkey\Base64Url;
use App\Auth\Passkey\PasskeyException;
use App\Auth\Passkey\PasskeySettings;
use App\Auth\Passkey\ReportUriPasskeyVerifier;
use App\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end exercise of the real library with a locally generated ES256 credential. This catches API
 * drift and the JSON/base64url/COSE plumbing that a browser would otherwise provide.
 */
final class ReportUriPasskeyVerifierTest extends TestCase
{
    private ReportUriPasskeyVerifier $verifier;
    private PasskeySettings $settings;

    protected function setUp(): void
    {
        if (!extension_loaded('openssl')) {
            self::markTestSkipped('OpenSSL is required for WebAuthn.');
        }

        $this->verifier = new ReportUriPasskeyVerifier();
        $this->settings = PasskeySettings::fromRequest([], new Request(
            'GET',
            '/',
            '',
            headers: ['host' => 'example.com'],
            server: ['HTTPS' => 'on'],
        ), 'Recipe Box') ?? throw new \RuntimeException('settings');
    }

    public function testRegistrationAndAuthenticationWithARealEs256Credential(): void
    {
        ['key' => $key, 'x' => $x, 'y' => $y] = $this->ecKey();
        $credentialId = random_bytes(32);

        $registration = $this->verifier->registrationOptions($this->settings, random_bytes(32), 'ed', 'Edna Editor', []);
        self::assertIsString($registration['options']['publicKey']['challenge']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $registration['options']['publicKey']['challenge']);
        self::assertSame('example.com', $registration['options']['publicKey']['rp']['id']);
        $attestation = $this->attestationObject($credentialId, $x, $y);
        $clientData = $this->clientData('webauthn.create', $registration['challenge']);

        $credential = $this->verifier->verifyRegistration($this->settings, $registration['challenge'], $clientData, $attestation);

        self::assertSame(Base64Url::encode($credentialId), $credential['credentialId']);
        self::assertStringContainsString('BEGIN PUBLIC KEY', $credential['publicKey']);
        self::assertSame(0, $credential['signCount']);

        $authentication = $this->verifier->authenticationOptions($this->settings, []);
        $assertionClientData = $this->clientData('webauthn.get', $authentication['challenge']);
        $authenticatorData = $this->authenticatorData(1);
        self::assertTrue(openssl_sign(
            $authenticatorData . hash('sha256', $assertionClientData, true),
            $signature,
            $key,
            OPENSSL_ALGO_SHA256,
        ));

        $counter = $this->verifier->verifyAuthentication(
            $this->settings,
            $authentication['challenge'],
            $assertionClientData,
            $authenticatorData,
            $signature,
            $credential,
        );

        self::assertSame(1, $counter);
    }

    public function testAWrongOriginIsRejectedBeforeTheSignatureIsChecked(): void
    {
        $registration = $this->verifier->registrationOptions($this->settings, random_bytes(32), 'ed', 'Edna Editor', []);
        $clientData = $this->clientData('webauthn.create', $registration['challenge'], 'https://evilexample.com');

        $this->expectException(PasskeyException::class);
        $this->verifier->verifyRegistration($this->settings, $registration['challenge'], $clientData, "\xA0");
    }

    public function testAReplayedSignatureCounterIsRejected(): void
    {
        ['key' => $key, 'x' => $x, 'y' => $y] = $this->ecKey();
        $credentialId = random_bytes(32);

        $registration = $this->verifier->registrationOptions($this->settings, random_bytes(32), 'ed', 'Edna Editor', []);
        $credential = $this->verifier->verifyRegistration(
            $this->settings,
            $registration['challenge'],
            $this->clientData('webauthn.create', $registration['challenge']),
            $this->attestationObject($credentialId, $x, $y),
        );
        $credential['signCount'] = 5;

        $authentication = $this->verifier->authenticationOptions($this->settings, []);
        $clientData = $this->clientData('webauthn.get', $authentication['challenge']);
        $authenticatorData = $this->authenticatorData(5);
        openssl_sign($authenticatorData . hash('sha256', $clientData, true), $signature, $key, OPENSSL_ALGO_SHA256);

        $this->expectException(PasskeyException::class);
        $this->verifier->verifyAuthentication(
            $this->settings,
            $authentication['challenge'],
            $clientData,
            $authenticatorData,
            $signature,
            $credential,
        );
    }

    /**
     * Generates the EC key used by the local credential. OpenSSL strips a leading zero byte from a coordinate,
     * while COSE/WebAuthn always sends 32 bytes, so both values are padded on the left.
     *
     * @return array{key: \OpenSSLAsymmetricKey, x: string, y: string}
     */
    private function ecKey(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);

        $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
        self::assertSame(32, strlen($x));
        self::assertSame(32, strlen($y));

        return ['key' => $key, 'x' => $x, 'y' => $y];
    }

    private function clientData(string $type, string $challenge, string $origin = 'https://example.com'): string
    {
        return (string) json_encode([
            'type' => $type,
            'challenge' => $challenge,
            'origin' => $origin,
            'crossOrigin' => false,
        ], JSON_THROW_ON_ERROR);
    }

    private function authenticatorData(int $counter): string
    {
        return hash('sha256', 'example.com', true) . "\x05" . pack('N', $counter);
    }

    private function attestationObject(string $credentialId, string $x, string $y): string
    {
        $authData = hash('sha256', 'example.com', true)
            . "\x45" // user present, user verified, attested credential data included
            . pack('N', 0)
            . str_repeat("\x00", 16) // AAGUID
            . pack('n', strlen($credentialId))
            . $credentialId
            . $this->coseKey($x, $y);

        return $this->cborMap(3)
            . $this->cborText('fmt') . $this->cborText('none')
            . $this->cborText('attStmt') . "\xA0"
            . $this->cborText('authData') . $this->cborBytes($authData);
    }

    private function coseKey(string $x, string $y): string
    {
        return $this->cborMap(5)
            . $this->cborInt(1) . $this->cborInt(2)       // kty: EC2
            . $this->cborInt(3) . $this->cborInt(-7)      // alg: ES256
            . $this->cborInt(-1) . $this->cborInt(1)      // crv: P-256
            . $this->cborInt(-2) . $this->cborBytes($x)
            . $this->cborInt(-3) . $this->cborBytes($y);
    }

    private function cborInt(int $value): string
    {
        return $value >= 0 ? $this->cborHead(0, $value) : $this->cborHead(1, -1 - $value);
    }

    private function cborBytes(string $value): string
    {
        return $this->cborHead(2, strlen($value)) . $value;
    }

    private function cborText(string $value): string
    {
        return $this->cborHead(3, strlen($value)) . $value;
    }

    private function cborMap(int $count): string
    {
        return chr(0xA0 | $count);
    }

    private function cborHead(int $major, int $length): string
    {
        $prefix = $major << 5;
        if ($length < 24) {
            return chr($prefix | $length);
        }
        if ($length < 256) {
            return chr($prefix | 24) . chr($length);
        }
        if ($length < 65536) {
            return chr($prefix | 25) . pack('n', $length);
        }

        return chr($prefix | 26) . pack('N', $length);
    }
}
