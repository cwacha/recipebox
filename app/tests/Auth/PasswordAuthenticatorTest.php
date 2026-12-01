<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Auth\Exception\ValidationFailed;

final class PasswordAuthenticatorTest extends AuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->writeDefaults('accounts', [
            'admin' => ['password' => $this->hash('secret-admin'), 'fullname' => 'Administrator', 'email' => ''],
            'bob' => ['password' => $this->hash('secret-bob'), 'fullname' => 'Bob', 'email' => 'bob@example.com'],
            'guest' => ['password' => '!', 'fullname' => 'Guest', 'email' => ''],
        ]);
    }

    public function testChecksPasswordsFromTheLoginFormAndBasicAuth(): void
    {
        $auth = $this->passwordAuthenticator();

        self::assertSame('admin', $auth->authenticate(['login_user' => 'admin', 'login_password' => 'secret-admin']));
        self::assertSame('admin', $auth->authenticate(['basic_user' => 'Admin', 'basic_password' => 'secret-admin']), 'account IDs are case insensitive');
        self::assertNull($auth->authenticate(['login_user' => 'admin', 'login_password' => 'wrong']));
        self::assertNull($auth->authenticate(['login_user' => 'nobody', 'login_password' => 'secret-admin']));
        self::assertNull($auth->authenticate([]));
        self::assertNull($auth->authenticate(['guest' => true]), 'guest belongs to the guest authenticator');
    }

    public function testMalformedAndConflictingCredentialsFailClosed(): void
    {
        $auth = $this->passwordAuthenticator();
        $admin = ['login_user' => 'admin', 'login_password' => 'secret-admin'];
        $bob = ['basic_user' => 'bob', 'basic_password' => 'secret-bob'];

        self::assertNull($auth->authenticate($admin + $bob), 'two different accounts');
        self::assertNull($auth->authenticate($admin + ['basic_user' => 'admin', 'basic_password' => 'wrong']), 'one source is wrong');
        self::assertSame('admin', $auth->authenticate($admin + ['basic_user' => 'admin', 'basic_password' => 'secret-admin']), 'sources agree');

        self::assertNull($auth->authenticate(['login_user' => 'admin']), 'password missing');
        self::assertNull($auth->authenticate(['login_user' => 'admin', 'login_password' => '']));
        self::assertNull($auth->authenticate(['login_user' => ['admin'], 'login_password' => 'secret-admin']), 'not a string');
        self::assertNull($auth->authenticate(['login_user' => "ad\0min", 'login_password' => 'secret-admin']));
    }

    public function testSupportsOnlyPasswordRequests(): void
    {
        $auth = $this->passwordAuthenticator();

        self::assertTrue($auth->supports(['login_user' => 'admin', 'login_password' => 'x']));
        self::assertTrue($auth->supports(['basic_user' => 'admin', 'basic_password' => 'x']));
        self::assertFalse($auth->supports(['token' => 'x']));
        self::assertFalse($auth->supports(['guest' => true]));
        self::assertFalse($auth->supports(['passkey' => []]));
    }

    public function testDisabledPasswordNeverAuthenticates(): void
    {
        $auth = $this->passwordAuthenticator();

        self::assertNull($auth->authenticate(['login_user' => 'guest', 'login_password' => '!']));
        self::assertNull($auth->authenticate(['login_user' => 'guest', 'login_password' => 'guest']));
        self::assertNull($auth->authenticate(['login_user' => 'guest', 'login_password' => '']));
        self::assertFalse($auth->canSignIn('guest'));
    }

    public function testPasswordsAreHashedExactlyOnceAndKeptWhenNotGiven(): void
    {
        $accounts = $this->accountProvider();
        $auth = $this->passwordAuthenticator($accounts);

        $accounts->setAccount('Carol', ['password' => $auth->hashPassword('carols-password'), 'fullname' => ' Carol ', 'email' => 'carol@example.com']);
        $stored = $accounts->getAccount('carol');
        self::assertSame('Carol', $stored['fullname']);
        self::assertNotSame('carols-password', $stored['password']);
        self::assertTrue(password_verify('carols-password', $stored['password']));

        // a value that already is a hash is stored as it is, not hashed again
        $accounts->setAccount('dave', ['password' => $auth->hashPassword($stored['password'])]);
        self::assertSame($stored['password'], $accounts->getAccount('dave')['password']);

        // updating other fields keeps the password
        $accounts->setAccount('carol', ['fullname' => 'Carol C.']);
        self::assertSame($stored['password'], $accounts->getAccount('carol')['password']);
        self::assertSame('Carol C.', $accounts->getAccount('carol')['fullname']);

        // no password given for a new account means it cannot sign in
        $accounts->setAccount('erin', ['fullname' => 'Erin']);
        self::assertSame('!', $accounts->getAccount('erin')['password']);
    }

    public function testRejectsInvalidPasswords(): void
    {
        $auth = $this->passwordAuthenticator();

        foreach (['short', str_repeat('a', 73)] as $password) {
            try {
                $auth->hashPassword($password);
                self::fail('password should be rejected');
            } catch (ValidationFailed $e) {
                self::assertArrayHasKey('password', $e->errors);
            }
        }

        self::assertSame('!', $auth->hashPassword('!'));
        $hash = $this->hash('something');
        self::assertSame($hash, $auth->hashPassword($hash));
    }

    public function testPasswordVersionAndDefaultPassword(): void
    {
        $auth = $this->passwordAuthenticator();

        self::assertTrue($auth->verifyPassword('bob', 'secret-bob'));
        self::assertFalse($auth->verifyPassword('bob', 'wrong'));
        self::assertNotNull($auth->passwordVersion('bob'));
        self::assertNotSame($auth->passwordVersion('bob'), $auth->passwordVersion('admin'));
        self::assertFalse($auth->usesDefaultPassword('admin'), 'the test hash is not the shipped password');
        self::assertNull($auth->passwordVersion('nobody'));
    }
}
