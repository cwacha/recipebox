<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Auth\Exception\ValidationFailed;

final class AccountProviderTest extends AuthTestCase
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

    public function testReadsAccountsFromDefaults(): void
    {
        $accounts = $this->accountProvider();

        self::assertSame('Administrator', $accounts->getAccount('admin')['fullname']);
        self::assertSame(['admin', 'bob', 'guest'], array_keys($accounts->getAccounts()));
        self::assertNull($accounts->getAccount('nobody'));
    }

    public function testCreatesUpdatesAndRemovesAccounts(): void
    {
        $accounts = $this->accountProvider();
        $hash = $this->hash('carols-password');

        $accounts->setAccount('Carol', ['password' => $hash, 'fullname' => ' Carol ', 'email' => 'carol@example.com']);
        self::assertSame('Carol', $accounts->getAccount('carol')['fullname']);
        self::assertSame($hash, $accounts->getAccount('carol')['password']);

        $accounts->setAccount('carol', ['fullname' => 'Carol C.']);
        self::assertSame($hash, $accounts->getAccount('carol')['password'], 'the hash is kept when no password is given');
        self::assertSame('Carol C.', $accounts->getAccount('carol')['fullname']);

        $accounts->setAccount('erin', ['fullname' => 'Erin']);
        self::assertSame('!', $accounts->getAccount('erin')['password'], 'new accounts without a password cannot sign in');

        $accounts->setAccount('guest', null);
        self::assertNull($accounts->getAccount('guest'));
    }

    public function testRejectsInvalidAccountData(): void
    {
        $accounts = $this->accountProvider();

        foreach ([
            ['x', ['email' => 'not-an-email'], 'email'],
            ['x', ['fullname' => str_repeat('n', 101)], 'fullname'],
            ['9starts-with-digit', [], 'id'],
            ['has space', [], 'id'],
            ['', [], 'id'],
        ] as [$id, $data, $field]) {
            try {
                $accounts->setAccount($id, $data);
                self::fail("$id " . json_encode($data) . ' should be rejected');
            } catch (ValidationFailed $e) {
                self::assertArrayHasKey($field, $e->errors);
            }
        }
        self::assertNull($accounts->getAccount('x'));
    }

    public function testChangesAreLocalAndSurviveReload(): void
    {
        $accounts = $this->accountProvider();
        $accounts->setAccount('carol', ['password' => $this->hash('carols-password')]);
        $accounts->setAccount('bob', ['fullname' => 'Robert']);
        $accounts->setAccount('guest', null);
        $accounts->saveAccounts();

        $reloaded = $this->accountProvider();
        self::assertSame('Robert', $reloaded->getAccount('bob')['fullname']);
        self::assertNull($reloaded->getAccount('guest'));
        self::assertSame(['admin', 'bob', 'carol'], array_keys($reloaded->getAccounts()));

        // defaults are not copied into the local file
        self::assertArrayNotHasKey('admin', $this->localFile('accounts'));
        self::assertNull($this->localFile('accounts')['guest'], 'a removed default is remembered as removed');
    }
}
