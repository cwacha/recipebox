<?php

declare(strict_types=1);

namespace Tests\Auth;

final class RememberMeAuthenticatorTest extends AuthTestCase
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

    public function testTokensExpireAndCanBeRevoked(): void
    {
        $auth = $this->rememberMeAuthenticator();

        $token = $auth->issueToken('bob', 3600);
        self::assertMatchesRegularExpression('/^[a-f0-9]{18}\.[a-f0-9]{64}$/', $token);
        self::assertTrue($auth->supports(['token' => $token]));
        self::assertSame('bob', $auth->authenticate(['token' => $token]));
        self::assertStringNotContainsString('secret-bob', (string) file_get_contents($this->dir . '/state/tokens.json'));
        self::assertStringNotContainsString(explode('.', $token)[1], (string) file_get_contents($this->dir . '/state/tokens.json'), 'only a hash of the secret is stored');

        $auth->revokeToken($token);
        self::assertNull($auth->authenticate(['token' => $token]));

        $expired = $auth->issueToken('bob', -10);
        self::assertNull($auth->authenticate(['token' => $expired]));

        $one = $auth->issueToken('bob', 3600);
        $two = $auth->issueToken('bob', 3600);
        $other = $auth->issueToken('admin', 3600);
        $auth->revokeTokens('bob');
        self::assertNull($auth->authenticate(['token' => $one]));
        self::assertNull($auth->authenticate(['token' => $two]));
        self::assertSame('admin', $auth->authenticate(['token' => $other]));
    }

    public function testTokensDoNotWorkForDisabledOrDeletedAccountsOrWhenGuessed(): void
    {
        $accounts = $this->accountProvider();
        $auth = $this->rememberMeAuthenticator($accounts);
        $token = $auth->issueToken('bob', 3600);

        [$selector] = explode('.', $token);
        self::assertNull($auth->authenticate(['token' => $selector . '.' . str_repeat('0', 64)]), 'right selector, wrong secret');
        self::assertNull($auth->authenticate(['token' => $token]), 'a guessed secret burns the token');

        $token = $auth->issueToken('bob', 3600);
        $accounts->setAccount('bob', ['password' => '!']);
        self::assertNull($auth->authenticate(['token' => $token]));

        self::assertNull($auth->authenticate(['token' => 'garbage']));
        self::assertNull($auth->authenticate(['token' => ['x']]));
    }
}
