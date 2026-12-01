<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Auth\Passkey\Base64Url;
use App\Auth\Passkey\PasskeyStore;
use App\Config\JsonFile;
use PHPUnit\Framework\TestCase;

final class PasskeyStoreTest extends TestCase
{
    private string $dir;
    private PasskeyStore $store;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/recipebox-passkeys-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $this->store = new PasskeyStore(new JsonFile($this->dir . '/passkeys.json'));
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/passkeys.json');
        @unlink($this->dir . '/passkeys.json.lock');
        @rmdir($this->dir);
    }

    public function testTheUserHandleIsStable(): void
    {
        $handle = $this->store->ensureHandle('ed');

        self::assertNotSame('', $handle);
        self::assertSame($handle, $this->store->ensureHandle('ed'));
        self::assertSame('ed', $this->store->accountForHandle($handle));
        self::assertNull($this->store->handle('nobody'));
    }

    public function testCredentialsAreStoredPerAccountAndFoundGlobally(): void
    {
        $id = Base64Url::encode('credential-one');
        self::assertFalse($this->store->hasCredentials('ed'));
        self::assertFalse($this->store->hasAnyCredentials());
        self::assertTrue($this->store->add('ed', $id, $this->credential('Laptop')));

        self::assertTrue($this->store->hasCredentials('ed'));
        self::assertTrue($this->store->hasAnyCredentials());
        self::assertSame([$id], $this->store->credentialIds('ed'));
        $found = $this->store->find($id);
        self::assertNotNull($found);
        self::assertSame('ed', $found['account']);
        self::assertSame('Laptop', $found['label']);
        self::assertSame([], $this->store->credentials('rd'));
    }

    public function testACredentialCannotBeRegisteredTwiceOrMovedToAnotherAccount(): void
    {
        $id = Base64Url::encode('credential-one');
        self::assertTrue($this->store->add('ed', $id, $this->credential('Laptop')));
        self::assertFalse($this->store->add('ed', $id, $this->credential('Again')));
        self::assertFalse($this->store->add('rd', $id, $this->credential('Stolen')));
        self::assertSame([], $this->store->credentials('rd'));
    }

    public function testAnAccountIsLimitedToTheMaximumNumberOfPasskeys(): void
    {
        for ($i = 0; $i < PasskeyStore::MAX_PER_ACCOUNT; $i++) {
            self::assertTrue($this->store->add('ed', Base64Url::encode('credential-' . $i), $this->credential('Key ' . $i)));
        }
        self::assertFalse($this->store->add('ed', Base64Url::encode('one-too-many'), $this->credential('Too many')));
    }

    public function testRemoveTouchAndAccountRemoval(): void
    {
        $id = Base64Url::encode('credential-one');
        $this->store->add('ed', $id, $this->credential('Laptop'));

        $this->store->touch('ed', $id, 7, 1700000000);
        self::assertSame(7, $this->store->credentials('ed')[$id]['signCount']);
        self::assertSame(1700000000, $this->store->credentials('ed')[$id]['lastUsed']);

        self::assertFalse($this->store->remove('rd', $id));
        self::assertTrue($this->store->remove('ed', $id));
        self::assertSame([], $this->store->credentials('ed'));
    }

    public function testLabelsAreCleanedUp(): void
    {
        self::assertSame('Passkey', PasskeyStore::label(" \n "));
        self::assertSame(str_repeat('a', PasskeyStore::MAX_LABEL_LENGTH), PasskeyStore::label(str_repeat('a', 100)));
        self::assertSame('My key', PasskeyStore::label("My\x00 key"));
    }

    public function testRemovingAnAccountRemovesItsPasskeys(): void
    {
        $this->store->ensureHandle('ed');
        $this->store->add('ed', Base64Url::encode('credential-one'), $this->credential('Laptop'));

        $this->store->removeAccount('ed');

        self::assertNull($this->store->handle('ed'));
        self::assertSame([], $this->store->credentials('ed'));
    }

    /** @return array<string, mixed> */
    private function credential(string $label): array
    {
        return [
            'publicKey' => "-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----\n",
            'signCount' => 0,
            'aaguid' => '00000000-0000-0000-0000-000000000000',
            'label' => $label,
            'backupEligible' => true,
            'backedUp' => false,
        ];
    }
}
