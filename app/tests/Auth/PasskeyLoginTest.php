<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Application;
use App\Auth\Passkey\Base64Url;
use App\Auth\Passkey\PasskeyStore;
use App\Auth\Passkey\PasskeyVerifierInterface;
use App\Config\JsonFile;

final class PasskeyLoginTest extends AuthWebTestCase
{
    private FakePasskeyVerifier $verifier;

    protected function setUp(): void
    {
        $this->verifier = new FakePasskeyVerifier();
        parent::setUp();
    }

    public function testTheUsernameFieldEnablesConditionalPasskeyUiOnlyWhenPasskeysExist(): void
    {
        $without = $this->browser(https: true, host: 'recipes.example.com');
        $body = $without->get('/login')->body();
        self::assertStringContainsString('autocomplete="username"', $body);
        self::assertStringNotContainsString('autocomplete="username webauthn"', $body);
        self::assertStringContainsString('data-conditional="0"', $body);

        $this->seedCredential('ed');
        $with = $this->browser(https: true, host: 'recipes.example.com');
        $body = $with->get('/login')->body();
        self::assertStringContainsString('autocomplete="username webauthn"', $body);
        self::assertStringContainsString('data-conditional="1"', $body);
        self::assertStringContainsString('id="passkeyLoginOptions"', $body);
        self::assertStringContainsString('"challenge"', $body);
    }

    public function testTheLoginPageOffersPasskeysOnlyOnASecureOrigin(): void
    {
        $secure = $this->browser(https: true, host: 'recipes.example.com');
        self::assertStringContainsString('btnPasskeyLogin', $secure->get('/login')->body());
        self::assertStringContainsString('passkey.js', $secure->get('/login')->body());

        $plain = $this->browser(host: 'recipes.example.com');
        self::assertStringNotContainsString('btnPasskeyLogin', $plain->get('/login')->body());

        $local = $this->browser(host: 'localhost:8000');
        self::assertStringContainsString('btnPasskeyLogin', $local->get('/login')->body());
    }

    public function testSigningInWithAPasskeyStartsTheSession(): void
    {
        $id = $this->seedCredential('ed');

        $browser = $this->browser(https: true, host: 'recipes.example.com');
        $options = $browser->json('POST', '/login/passkey/options', ['username' => 'ed']);
        self::assertSame(200, $options->status());
        self::assertArrayHasKey('publicKey', Browser::data($options));

        $login = $browser->json('POST', '/login/passkey', [
            'rawId' => $id,
            'clientDataJSON' => Base64Url::encode('client-data'),
            'authenticatorData' => Base64Url::encode('authenticator-data'),
            'signature' => Base64Url::encode('signature'),
            'userHandle' => $this->handle('ed'),
            'next' => '/recipes/new',
        ]);

        self::assertSame(200, $login->status());
        self::assertSame('/recipes/new', Browser::data($login)['redirect']);
        self::assertSame('ed', $browser->account());
        self::assertStringContainsString('Welcome back, Edna Editor', $this->flashMessages($browser));
        self::assertSame(1, $this->credential('ed', $id)['signCount'], 'the signature counter is updated');
    }

    public function testAnUnknownCredentialIsRejectedWithoutRevealingWhetherAnAccountExists(): void
    {
        $this->seedCredential('ed');
        $browser = $this->browser(https: true, host: 'recipes.example.com');
        $browser->json('POST', '/login/passkey/options', ['username' => 'ed']);

        $login = $browser->json('POST', '/login/passkey', [
            'rawId' => Base64Url::encode('does-not-exist'),
            'clientDataJSON' => Base64Url::encode('client-data'),
            'authenticatorData' => Base64Url::encode('authenticator-data'),
            'signature' => Base64Url::encode('signature'),
        ]);

        self::assertSame(401, $login->status());
        self::assertSame('Passkey sign-in failed.', Browser::data($login)['error']);
        self::assertNull($browser->account());
    }

    public function testADisabledAccountCannotSignInWithAPasskey(): void
    {
        $id = $this->seedCredential('locked');
        $browser = $this->browser(https: true, host: 'recipes.example.com');
        $browser->json('POST', '/login/passkey/options', ['username' => 'locked']);

        $login = $browser->json('POST', '/login/passkey', $this->assertion($id));

        self::assertSame(401, $login->status());
        self::assertNull($browser->account());
    }

    public function testAChallengeCannotBeReplayed(): void
    {
        $id = $this->seedCredential('ed');
        $browser = $this->browser(https: true, host: 'recipes.example.com');
        $browser->json('POST', '/login/passkey/options', ['username' => 'ed']);
        $assertion = $this->assertion($id);

        self::assertSame(200, $browser->json('POST', '/login/passkey', $assertion)->status());
        self::assertSame(400, $browser->json('POST', '/login/passkey', $assertion)->status());
    }

    public function testPasskeySignInNeedsACsrfToken(): void
    {
        $this->seedCredential('ed');
        $browser = $this->browser(https: true, host: 'recipes.example.com');

        self::assertSame(403, $browser->json('POST', '/login/passkey/options', ['username' => 'ed'], withToken: false)->status());
        self::assertSame(403, $browser->json('POST', '/login/passkey', [], withToken: false)->status());
    }

    public function testRepeatedFailuresAreThrottled(): void
    {
        $id = $this->seedCredential('ed');
        $this->verifier->failAuthentication = true;
        $browser = $this->browser(https: true, host: 'recipes.example.com');

        for ($i = 0; $i < 5; $i++) {
            $browser->json('POST', '/login/passkey/options', ['username' => 'ed']);
            self::assertSame(401, $browser->json('POST', '/login/passkey', $this->assertion($id))->status());
        }

        $browser->json('POST', '/login/passkey/options', ['username' => 'ed']);
        self::assertSame(429, $browser->json('POST', '/login/passkey', $this->assertion($id))->status());
    }

    public function testThePasskeyFlowIsUnavailableWithoutAHost(): void
    {
        $browser = $this->browser();
        $options = $browser->json('POST', '/login/passkey/options', ['username' => 'ed']);

        self::assertSame(404, $options->status());
    }

    public function testRememberMeIssuesACookieAfterPasskeySignIn(): void
    {
        $id = $this->seedCredential('ed');
        $browser = $this->browser(https: true, host: 'recipes.example.com');
        $browser->json('POST', '/login/passkey/options', ['username' => 'ed']);
        $assertion = $this->assertion($id) + ['remember' => true];

        $login = $browser->json('POST', '/login/passkey', $assertion);

        self::assertSame(200, $login->status());
        self::assertArrayHasKey('recipebox_remember', $browser->cookies);
    }

    /** @return array<string, string> */
    private function assertion(string $id): array
    {
        return [
            'rawId' => $id,
            'clientDataJSON' => Base64Url::encode('client-data'),
            'authenticatorData' => Base64Url::encode('authenticator-data'),
            'signature' => Base64Url::encode('signature'),
            'userHandle' => $this->handle('ed'),
        ];
    }

    private function seedCredential(string $account): string
    {
        $store = $this->passkeys();
        $store->ensureHandle($account);
        $id = Base64Url::encode('credential-' . $account);
        self::assertTrue($store->add($account, $id, [
            'publicKey' => "-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----\n",
            'signCount' => 0,
            'aaguid' => '',
            'label' => 'Test key',
            'backupEligible' => false,
            'backedUp' => false,
        ]));

        return $id;
    }

    private function passkeys(): PasskeyStore
    {
        return new PasskeyStore(new JsonFile(STATEDIR . '/passkeys.json'));
    }

    private function handle(string $account): string
    {
        return (string) $this->passkeys()->handle($account);
    }

    /** @return array<string, mixed> */
    private function credential(string $account, string $id): array
    {
        return $this->passkeys()->credentials($account)[$id] ?? [];
    }

    protected function app(array $auth = [], ?PasskeyVerifierInterface $passkeyVerifier = null): Application
    {
        return parent::app($auth, $passkeyVerifier ?? $this->verifier);
    }
}
