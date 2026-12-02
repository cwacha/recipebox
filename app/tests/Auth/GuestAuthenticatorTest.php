<?php

declare(strict_types=1);

namespace Tests\Auth;

final class GuestAuthenticatorTest extends AuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->writeDefaults('accounts', [
            'guest' => ['password' => '!', 'fullname' => 'Guest', 'email' => ''],
        ]);
    }

    public function testGuestIsOnlyAvailableWhenEnabled(): void
    {
        self::assertSame('guest', $this->guestAuthenticator(true)->authenticate(['guest' => true]));
        self::assertNull($this->guestAuthenticator(false)->authenticate(['guest' => true]));
        self::assertNull($this->guestAuthenticator(true)->authenticate(['guest' => false]));
    }

    public function testGuestIsUnavailableWhenTheAccountDoesNotExist(): void
    {
        $this->writeDefaults('accounts', [
            'admin' => ['password' => '!', 'fullname' => 'Administrator', 'email' => ''],
        ]);

        self::assertNull($this->guestAuthenticator(true)->authenticate(['guest' => true]));
    }

    public function testGuestIsOnlyAFallbackNextToRealCredentials(): void
    {
        $guest = $this->guestAuthenticator(true);

        self::assertTrue($guest->supports(['guest' => true]));
        self::assertFalse($guest->supports(['guest' => true, 'login_user' => 'admin']));
        self::assertFalse($guest->supports(['guest' => true, 'token' => 'x']));
        self::assertFalse($guest->supports(['guest' => true, 'passkey' => []]));
        self::assertFalse($guest->supports(['guest' => false]));
    }
}
