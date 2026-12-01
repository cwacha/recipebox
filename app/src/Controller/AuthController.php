<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Identity;
use App\Auth\Passkey\PasskeyChallenge;
use App\Auth\Passkey\PasskeySettings;
use App\Auth\Passkey\PasskeySetup;
use App\Auth\Passkey\PasskeyStore;
use App\Auth\Passkey\PasskeyVerifierInterface;
use App\Auth\SecurityController;
use App\Auth\WebAuth;
use App\Http\Request;
use App\Http\Response;
use App\Http\SafePath;
use App\View\View;
use Throwable;

/** Sign in, sign out and changing the own password. */
final class AuthController extends AbstractController
{
    public function __construct(
        private readonly SecurityController $security,
        private readonly WebAuth $webAuth,
        private readonly string $templateDir,
        private readonly bool $guestsAllowed,
        private readonly PasskeyStore $passkeys,
        private readonly PasskeyVerifierInterface $passkeyVerifier,
        private readonly array $authConfig = [],
    ) {
    }

    public function loginForm(Request $request): Response
    {
        $identity = $this->identity($request);
        if (!$this->security->isEnabled() || $identity->isUser()) {
            return $this->redirect($request->basePath . $this->safeNext($request->query('next')), 302);
        }

        return $this->loginPage($request, $this->safeNext($request->query('next')), '', null);
    }

    public function login(Request $request): Response
    {
        $username = trim((string) ($request->post['username'] ?? ''));
        $password = (string) ($request->post['password'] ?? '');
        $next = $this->safeNext((string) ($request->post['next'] ?? ''));

        [$account, $retryAfter] = $this->webAuth->attempt($request, $username, $password);

        if ($account === null) {
            $error = $retryAfter > 0
                ? $this->t($request, 'auth.too_many_attempts', ['minutes' => (int) ceil($retryAfter / 60)], sprintf('Too many failed attempts. Please wait %d minute(s) before trying again.', (int) ceil($retryAfter / 60)))
                : $this->t($request, 'auth.invalid_credentials', fallback: 'Invalid username or password.');

            return $this->loginPage($request, $next, $username, $error, $retryAfter > 0 ? 429 : 401);
        }

        $session = $request->session();
        $this->webAuth->startSession($session, $account);
        $session->flash('success', $this->t($request, 'auth.welcome_back', ['name' => $this->security->getPublicAccount($account)['fullname'] ?: $account], 'Welcome back, ' . ($this->security->getPublicAccount($account)['fullname'] ?: $account) . '.'));
        $defaultPassword = $this->security->usesDefaultPassword($account);
        if ($defaultPassword) {
            $session->flash('warning', $this->t($request, 'auth.default_password_warning', fallback: 'This account still has the default password. Please change it now.'));
            $next = '/account/password';
        }

        $remember = !empty($request->post['remember']);
        if (!$remember && !$defaultPassword && $this->passkeySetupRequested($request, $account)) {
            PasskeySetup::authorize($session, $account);
            $next = '/account/passkey-setup?next=' . rawurlencode(str_starts_with($next, '/account/passkey-setup') ? '/' : $next);
        }

        $response = $this->redirect($request->basePath . $next, 303);
        if ($remember && ($cookie = $this->webAuth->rememberCookie($request, $account)) !== null) {
            $response->addCookie($cookie);
        }

        return $response;
    }

    /** The login page's script only sends this when the device supports platform passkeys and the prompt was not dismissed. */
    private function passkeySetupRequested(Request $request, string $account): bool
    {
        $supported = $request->post['passkey_setup_supported'] ?? '';
        if (!is_string($supported) || $supported !== '1') {
            return false;
        }
        if (PasskeySettings::fromRequest($this->authConfig, $request, $this->appTitle($request)) === null) {
            return false;
        }
        if (!$this->security->hasPermission($account, '/account/password')) {
            return false;
        }

        return !$this->passkeys->hasCredentials($account);
    }

    public function logout(Request $request): Response
    {
        $response = $this->redirect($request->basePath . '/', 303);
        foreach ($this->webAuth->signOut($request, $request->session()) as $cookie) {
            $response->addCookie($cookie);
        }
        $request->session()->flash('success', $this->t($request, 'auth.signed_out', fallback: 'You have been signed out.'));

        return $response;
    }

    public function passwordForm(Request $request): Response
    {
        return $this->passwordPage($request, []);
    }

    public function passwordSave(Request $request): Response
    {
        $account = $this->identity($request)->accountId;
        if ($account === null || !$this->identity($request)->isUser()) {
            return $this->redirect($request->basePath . '/login', 302);
        }

        $errors = [];
        if (!$this->security->verifyPassword($account, (string) ($request->post['current_password'] ?? ''))) {
            $errors['current_password'] = $this->t($request, 'auth.current_password_wrong', fallback: 'The current password is not correct.');
        }
        $new = (string) ($request->post['new_password'] ?? '');
        if ($new !== (string) ($request->post['confirm_password'] ?? '')) {
            $errors['confirm_password'] = $this->t($request, 'auth.passwords_differ', fallback: 'The two new passwords are not the same.');
        }

        if ($errors === []) {
            try {
                $this->security->changePassword($account, $new);
            } catch (\App\Auth\Exception\ValidationFailed $e) {
                $errors = ['new_password' => $e->errors['password'] ?? $e->getMessage()];
            }
        }
        if ($errors !== []) {
            return $this->passwordPage($request, $errors, 422);
        }

        $this->webAuth->refreshSession($request->session(), $account);
        $request->session()->flash('success', $this->t($request, 'auth.password_changed', fallback: 'Your password has been changed.'));

        return $this->redirect($request->basePath . '/', 303);
    }

    /** @param array<string, string> $errors */
    private function passwordPage(Request $request, array $errors, int $status = 200): Response
    {
        $identity = $this->identity($request);

        return $this->html($this->view($request)->page('account_password', [
            'accountId' => $identity->accountId,
            'errors' => $errors,
        ], $this->t($request, 'auth.change_password', fallback: 'Change password') . ' – ' . $this->appTitle($request)), $status);
    }

    private function loginPage(Request $request, string $next, string $username, ?string $error, int $status = 200): Response
    {
        $settings = PasskeySettings::fromRequest($this->authConfig, $request, $this->appTitle($request));
        $passkeyEnabled = $settings !== null;
        $passkeysAvailable = $passkeyEnabled && $this->passkeys->hasAnyCredentials();
        $passkeyConditionalOptions = null;

        // Build the conditional-UI options while rendering the page. iOS needs the pending request
        // before the username field gets focus; fetching them from JavaScript is too late.
        if ($passkeyEnabled && $passkeysAvailable && $username === '') {
            try {
                $result = $this->passkeyVerifier->authenticationOptions($settings, []);
                PasskeyChallenge::put($request->session(), PasskeyChallenge::LOGIN, $result['challenge'], null);
                $passkeyConditionalOptions = $result['options'];
            } catch (Throwable $e) {
                error_log('[passkey] could not prepare conditional sign-in: ' . $e->getMessage());
            }
        }

        return $this->html($this->view($request)->page('login', [
            'next' => $next,
            'username' => $username,
            'error' => $error,
            'guestsAllowed' => $this->guestsAllowed,
            'passkeyEnabled' => $passkeyEnabled,
            'passkeyConditionalOptions' => $passkeyConditionalOptions,
        ], $this->t($request, 'common.sign_in', fallback: 'Sign in') . ' – ' . $this->appTitle($request), 'login', $passkeyEnabled ? ['passkey.js'] : []), $status);
    }

    /** Only paths inside this application are accepted as the place to go after signing in. */
    private function safeNext(string $next): string
    {
        return SafePath::next($next);
    }

    private function identity(Request $request): Identity
    {
        return $request->attribute('identity');
    }

    private function view(Request $request): View
    {
        return View::forRequest($this->templateDir, $request);
    }
}
