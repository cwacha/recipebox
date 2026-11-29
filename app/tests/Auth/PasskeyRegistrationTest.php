<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Application;
use App\Auth\Passkey\Base64Url;
use App\Auth\Passkey\PasskeyStore;
use App\Config\JsonFile;

final class PasskeyRegistrationTest extends AuthWebTestCase
{
    private FakePasskeyVerifier $verifier;

    protected function setUp(): void
    {
        $this->verifier = new FakePasskeyVerifier();
        parent::setUp();
    }

    public function testThePageListsPasskeysAndOffersTheAddForm(): void
    {
        $browser = $this->signedIn('ed');

        $page = $browser->get('/account/passkeys');
        self::assertSame(200, $page->status());
        self::assertStringContainsString('Add a passkey', $page->body());
        self::assertStringContainsString('btnAddPasskey', $page->body());
        self::assertStringContainsString('passkey.js', $page->body());
    }

    public function testAddingAPasskeyRequiresTheCurrentPassword(): void
    {
        $browser = $this->signedIn('ed');

        $wrong = $browser->json('POST', '/account/passkeys/options', ['password' => 'nope']);
        self::assertSame(422, $wrong->status());
        self::assertSame('The current password is not correct.', Browser::data($wrong)['error']);

        $options = $browser->json('POST', '/account/passkeys/options', ['password' => 'editorpass1']);
        self::assertSame(200, $options->status());
        self::assertArrayHasKey('challenge', Browser::data($options)['publicKey']);

        $registered = $browser->json(
            'POST',
            '/account/passkeys/register',
            $this->registration(),
            ['user-agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36'],
        );
        self::assertSame(201, $registered->status());
        self::assertSame('/account/passkeys', Browser::data($registered)['redirect']);
        self::assertCount(1, $this->passkeys()->credentials('ed'));
        self::assertSame('Mac · Chrome', $this->passkeys()->credentials('ed')[Base64Url::encode('registered-1')]['label']);
    }

    public function testTheSameCredentialCannotBeRegisteredTwice(): void
    {
        $browser = $this->signedIn('ed');

        $browser->json('POST', '/account/passkeys/options', ['password' => 'editorpass1']);
        self::assertSame(201, $browser->json('POST', '/account/passkeys/register', $this->registration())->status());

        $this->verifier->fixedCredentialId = 'registered-1';
        $browser->json('POST', '/account/passkeys/options', ['password' => 'editorpass1']);
        self::assertSame(409, $browser->json('POST', '/account/passkeys/register', $this->registration())->status());
    }

    public function testRemovingAPasskeyNeedsNoPassword(): void
    {
        $browser = $this->signedIn('ed');
        $browser->json('POST', '/account/passkeys/options', ['password' => 'editorpass1']);
        $browser->json('POST', '/account/passkeys/register', $this->registration());
        $id = Base64Url::encode('registered-1');

        $removed = $browser->post('/account/passkeys/delete', ['credential_id' => $id]);

        self::assertSame(303, $removed->status());
        self::assertSame([], $this->passkeys()->credentials('ed'));
    }

    public function testAnAccountCannotRemoveAnotherAccountsPasskey(): void
    {
        $this->seedCredential('rd', 'reader-key');
        $browser = $this->signedIn('ed');

        $browser->post('/account/passkeys/delete', ['credential_id' => Base64Url::encode('reader-key')]);

        self::assertCount(1, $this->passkeys()->credentials('rd'));
    }

    public function testAnAdminPasswordResetRemovesAllPasskeys(): void
    {
        $this->seedCredential('ed', 'editor-key');

        $admin = $this->signedIn('admin');
        $reset = $admin->post('/admin/account/password', [
            'id' => 'ed',
            'new_password' => 'a-new-password',
            'confirm_password' => 'a-new-password',
        ]);

        self::assertSame(303, $reset->status());
        self::assertSame([], $this->passkeys()->credentials('ed'));
    }

    public function testTheFeatureCanBeDisabled(): void
    {
        $app = $this->app(['passkeys_enabled' => false], $this->verifier);
        $browser = $this->browser(https: true, app: $app, host: 'recipes.example.com');
        $browser->login('ed', 'editorpass1');

        $page = $browser->get('/account/passkeys');
        self::assertSame(200, $page->status());
        self::assertStringNotContainsString('btnAddPasskey', $page->body());
        self::assertStringContainsString('Passkeys are not available', $page->body());

        self::assertSame(404, $browser->json('POST', '/account/passkeys/options', ['password' => 'editorpass1'])->status());
    }

    public function testPasswordLoginOffersTheSetupPageWhenSupportedAndTheAccountHasNoPasskeys(): void
    {
        $browser = $this->browser(https: true, app: $this->fakeApp(), host: 'recipes.example.com');
        $login = $browser->post('/login', [
            'username' => 'ed',
            'password' => 'editorpass1',
            'next' => '/recipes/new',
            'passkey_setup_supported' => '1',
        ]);

        self::assertSame(303, $login->status());
        self::assertSame('/account/passkey-setup?next=%2Frecipes%2Fnew', Browser::location($login));

        $setup = $browser->get('/account/passkey-setup', ['next' => '/recipes/new']);
        self::assertSame(200, $setup->status());
        self::assertStringContainsString('btnSetupPasskey', $setup->body());
        self::assertStringContainsString('btnDismissPasskeySetup', $setup->body());
        self::assertStringContainsString('data-next="/recipes/new"', $setup->body());
        self::assertStringContainsString('data-next-url="/recipes/new"', $setup->body());

        // The recent password login authorizes registration without asking for the password again.
        $options = $browser->json('POST', '/account/passkeys/options', []);
        self::assertSame(200, $options->status());
        $registered = $browser->json('POST', '/account/passkeys/register', $this->registration() + ['next' => '/recipes/new']);
        self::assertSame(201, $registered->status());
        self::assertSame('/recipes/new', Browser::data($registered)['redirect']);
        self::assertCount(1, $this->passkeys()->credentials('ed'));

        // The authorization was consumed.
        self::assertSame(422, $browser->json('POST', '/account/passkeys/options', [])->status());
    }

    public function testRememberMeSkipsTheSetupPage(): void
    {
        $browser = $this->browser(https: true, app: $this->fakeApp(), host: 'recipes.example.com');
        $login = $browser->post('/login', [
            'username' => 'ed',
            'password' => 'editorpass1',
            'next' => '/recipes/new',
            'passkey_setup_supported' => '1',
            'remember' => '1',
        ]);

        self::assertSame(303, $login->status());
        self::assertSame('/recipes/new', Browser::location($login));
    }

    public function testAnAccountWithAPasskeySkipsTheSetupPage(): void
    {
        $this->seedCredential('ed', 'editor-key');
        $browser = $this->browser(https: true, app: $this->fakeApp(), host: 'recipes.example.com');
        $login = $browser->post('/login', [
            'username' => 'ed',
            'password' => 'editorpass1',
            'next' => '/recipes/new',
            'passkey_setup_supported' => '1',
        ]);

        self::assertSame(303, $login->status());
        self::assertSame('/recipes/new', Browser::location($login));
    }

    public function testUnsupportedDevicesSkipTheSetupPage(): void
    {
        $browser = $this->browser(https: true, app: $this->fakeApp(), host: 'recipes.example.com');
        $login = $browser->post('/login', [
            'username' => 'ed',
            'password' => 'editorpass1',
            'next' => '/recipes/new',
        ]);

        self::assertSame(303, $login->status());
        self::assertSame('/recipes/new', Browser::location($login));
    }

    public function testTheSetupPageRedirectsWhenThereIsNoAuthorization(): void
    {
        $browser = $this->signedIn('ed');

        $setup = $browser->get('/account/passkey-setup', ['next' => '/recipes/new']);

        self::assertSame(303, $setup->status());
        self::assertSame('/recipes/new', Browser::location($setup));
    }

    private function signedIn(string $account): Browser
    {
        $browser = $this->browser(https: true, app: $this->fakeApp(), host: 'recipes.example.com');
        $password = $account === 'admin' ? 'adminpass1' : 'editorpass1';
        self::assertSame(303, $browser->login($account, $password)->status());

        return $browser;
    }

    private function fakeApp(): Application
    {
        return $this->app([], $this->verifier);
    }

    /** @return array<string, string> */
    private function registration(): array
    {
        return [
            'clientDataJSON' => Base64Url::encode('client-data'),
            'attestationObject' => Base64Url::encode('attestation-object'),
        ];
    }

    private function seedCredential(string $account, string $id): void
    {
        $store = $this->passkeys();
        $store->ensureHandle($account);
        self::assertTrue($store->add($account, Base64Url::encode($id), [
            'publicKey' => "-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----\n",
            'signCount' => 0,
            'aaguid' => '',
            'label' => 'Test key',
            'backupEligible' => false,
            'backedUp' => false,
        ]));
    }

    private function passkeys(): PasskeyStore
    {
        return new PasskeyStore(new JsonFile(STATEDIR . '/passkeys.json'));
    }
}
