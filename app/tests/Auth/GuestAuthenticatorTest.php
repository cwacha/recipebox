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
        self::assertSame('guest', $this->guestAuthenticator('guest')->authenticate(['guest' => true]));
        self::assertNull($this->guestAuthenticator(null)->authenticate(['guest' => true]));
        self::assertNull($this->guestAuthenticator('')->authenticate(['guest' => true]));
        self::assertNull($this->guestAuthenticator('missing')->authenticate(['guest' => true]), 'configured guest account does not exist');
        self::assertNull($this->guestAuthenticator('guest')->authenticate(['guest' => false]));
    }

    public function testGuestIsOnlyAFallbackNextToRealCredentials(): void
    {
        $guest = $this->guestAuthenticator('guest');

        self::assertTrue($guest->supports(['guest' => true]));
        self::assertFalse($guest->supports(['guest' => true, 'login_user' => 'admin']));
        self::assertFalse($guest->supports(['guest' => true, 'token' => 'x']));
        self::assertFalse($guest->supports(['guest' => true, 'passkey' => []]));
        self::assertFalse($guest->supports(['guest' => false]));
    }
}
