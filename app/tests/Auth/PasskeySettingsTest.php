<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Auth\Passkey\PasskeySettings;
use App\Http\Request;
use PHPUnit\Framework\TestCase;

final class PasskeySettingsTest extends TestCase
{
    public function testTheFeatureCanBeSwitchedOff(): void
    {
        self::assertNull(PasskeySettings::fromRequest(['passkeys_enabled' => false], $this->request('recipes.example.com', true), 'Recipe Box'));
    }

    public function testTheRelyingPartyIsDerivedFromTheRequest(): void
    {
        $settings = PasskeySettings::fromRequest([], $this->request('recipes.example.com', true), 'Recipe Box');

        self::assertNotNull($settings);
        self::assertSame('recipes.example.com', $settings->rpId);
        self::assertSame('https://recipes.example.com', $settings->origin);
        self::assertSame('Recipe Box', $settings->rpName);
    }

    public function testLocalhostWorksWithoutHttpsButOtherHostsDoNot(): void
    {
        $local = PasskeySettings::fromRequest([], $this->request('localhost:8000', false), 'Recipe Box');
        self::assertNotNull($local);
        self::assertSame('localhost', $local->rpId);
        self::assertSame('http://localhost:8000', $local->origin);

        self::assertNull(PasskeySettings::fromRequest([], $this->request('recipes.example.com', false), 'Recipe Box'));
    }

    public function testExplicitSettingsWinAndAreValidated(): void
    {
        $settings = PasskeySettings::fromRequest([
            'passkey_rp_id' => 'example.com',
            'passkey_origin' => 'https://recipes.example.com',
        ], $this->request('internal:8080', false), 'Recipe Box');

        self::assertNotNull($settings);
        self::assertSame('example.com', $settings->rpId);
        self::assertSame('https://recipes.example.com', $settings->origin);
    }

    public function testTheOriginMustBelongToTheRelyingParty(): void
    {
        self::assertNull(PasskeySettings::fromRequest([
            'passkey_rp_id' => 'example.com',
            'passkey_origin' => 'https://evilexample.com',
        ], $this->request('anything', true), 'Recipe Box'));

        self::assertNull(PasskeySettings::fromRequest([
            'passkey_rp_id' => 'other.example',
            'passkey_origin' => 'https://recipes.example.com',
        ], $this->request('anything', true), 'Recipe Box'));
    }

    public function testAnIpAddressCannotBeARelyingParty(): void
    {
        self::assertNull(PasskeySettings::fromRequest([], $this->request('192.0.2.10:8443', true), 'Recipe Box'));
    }

    public function testAReverseProxyOriginCanBePinned(): void
    {
        $settings = PasskeySettings::fromRequest([
            'passkey_rp_id' => 'recipes.example.com',
            'passkey_origin' => 'https://recipes.example.com/',
        ], $this->request('127.0.0.1:8080', false), 'Recipe Box');

        self::assertNotNull($settings);
        self::assertSame('https://recipes.example.com', $settings->origin);
    }

    private function request(string $host, bool $https): Request
    {
        return new Request(
            'GET',
            '/',
            '',
            headers: ['host' => $host],
            server: ['HTTPS' => $https ? 'on' : '', 'REMOTE_ADDR' => '127.0.0.1'],
        );
    }
}
