<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Identity;
use App\Auth\Contract\PasskeyAuthenticatorInterface;
use App\Auth\Passkey\Base64Url;
use App\Auth\Passkey\DeviceName;
use App\Auth\Passkey\PasskeyChallenge;
use App\Auth\Passkey\PasskeySettings;
use App\Auth\Passkey\PasskeySetup;
use App\Auth\SecurityController;
use App\Auth\WebAuth;
use App\Http\Request;
use App\Http\Response;
use App\Http\SafePath;
use App\View\View;
use Throwable;

/** Registering, managing and signing in with passkeys. */
final class PasskeyController extends AbstractController
{
    public function __construct(
        private readonly SecurityController $security,
        private readonly WebAuth $webAuth,
        private readonly string $templateDir,
    ) {
    }

    public function index(Request $request): Response
    {
        $account = $this->currentUser($request);
        if ($account === null) {
            return $this->redirect($request->basePath . '/login', 302);
        }

        $passkeys = $this->passkeyAuthenticator();
        $settings = $this->settings($request);
        $credentials = [];
        foreach ($passkeys?->passkeyCredentials($account) ?? [] as $id => $credential) {
            if (!is_array($credential)) {
                continue;
            }
            $credentials[] = [
                'id' => (string) $id,
                'label' => is_string($credential['label'] ?? null) ? $credential['label'] : 'Passkey',
                'created' => $this->date((int) ($credential['created'] ?? 0)),
                'lastUsed' => $this->date((int) ($credential['lastUsed'] ?? 0)),
                'backedUp' => (bool) ($credential['backedUp'] ?? false),
            ];
        }
        usort($credentials, static fn (array $a, array $b): int => strcmp($b['created'], $a['created']));

        return $this->html($this->view($request)->page('account_passkeys', [
            'accountId' => $account,
            'credentials' => $credentials,
            'passkeyEnabled' => $settings !== null,
        ], $this->t($request, 'auth.passkeys', fallback: 'Passkeys') . ' – ' . $this->appTitle($request), 'account', $settings !== null ? ['passkey.js'] : []));
    }

    public function setup(Request $request): Response
    {
        $account = $this->currentUser($request);
        if ($account === null) {
            return $this->redirect($request->basePath . '/login', 302);
        }

        $next = SafePath::next($request->query('next'));
        if (str_starts_with($next, '/account/passkey-setup')) {
            $next = '/';
        }

        $settings = $this->settings($request);
        $passkeys = $this->passkeyAuthenticator();
        if ($settings === null
            || $passkeys === null
            || $passkeys->hasPasskeys($account)
            || !PasskeySetup::isAuthorized($request->session(), $account)
        ) {
            return $this->redirect($request->basePath . $next, 303);
        }

        return $this->html($this->view($request)->page('account_passkey_setup', [
            'accountId' => $account,
            'next' => $next,
        ], $this->t($request, 'auth.passkey_setup_title', fallback: 'Set up a passkey') . ' – ' . $this->appTitle($request), 'account', ['passkey.js']));
    }

    public function options(Request $request): Response
    {
        $account = $this->currentUser($request);
        if ($account === null) {
            return $this->json(['error' => $this->t($request, 'auth.please_sign_in', fallback: 'Please sign in.')], 401);
        }

        $settings = $this->settings($request);
        $passkeys = $this->passkeyAuthenticator();
        if ($settings === null || $passkeys === null) {
            return $this->json(['error' => $this->t($request, 'auth.passkey_unavailable', fallback: 'Passkeys are not available on this connection.')], 404);
        }

        $body = $request->json();
        $password = $this->bodyString($body, 'password');
        if ($password !== '') {
            if (!$this->security->verifyPassword($account, $password)) {
                return $this->json(['error' => $this->t($request, 'auth.current_password_wrong', fallback: 'The current password is not correct.')], 422);
            }
        } elseif (!PasskeySetup::isAuthorized($request->session(), $account)) {
            return $this->json(['error' => $this->t($request, 'auth.passkey_setup_expired', fallback: 'Your sign-in confirmation has expired. Please add the passkey from your account page.')], 422);
        }

        $public = $this->security->getPublicAccount($account);
        $fullname = is_array($public) ? ($public['fullname'] ?? null) : null;
        $displayName = is_string($fullname) && trim($fullname) !== '' ? $fullname : $account;

        try {
            $result = $passkeys->registrationOptions($settings, $account, $displayName);
        } catch (Throwable $e) {
            error_log('[passkey] could not create registration options: ' . $e->getMessage());

            return $this->json(['error' => $this->t($request, 'auth.passkey_failed', fallback: 'The passkey could not be created.')], 500);
        }

        PasskeyChallenge::put($request->session(), PasskeyChallenge::REGISTER, $result['challenge'], $account);

        return $this->json($result['options']);
    }

    public function register(Request $request): Response
    {
        $account = $this->currentUser($request);
        if ($account === null || $this->security->getAccount($account) === null) {
            return $this->json(['error' => $this->t($request, 'auth.please_sign_in', fallback: 'Please sign in.')], 401);
        }

        $settings = $this->settings($request);
        $passkeys = $this->passkeyAuthenticator();
        $challenge = PasskeyChallenge::take($request->session(), PasskeyChallenge::REGISTER);
        if ($settings === null || $passkeys === null || $challenge === null || $challenge['account'] !== $account) {
            return $this->json(['error' => $this->t($request, 'auth.passkey_expired', fallback: 'The passkey request has expired. Please try again.')], 400);
        }

        $body = $request->json();
        $clientDataJSON = $this->binary($body['clientDataJSON'] ?? null);
        $attestationObject = $this->binary($body['attestationObject'] ?? null);
        if ($clientDataJSON === null || $attestationObject === null) {
            return $this->json(['error' => $this->t($request, 'auth.passkey_failed', fallback: 'The passkey could not be created.')], 400);
        }

        try {
            $credential = $passkeys->verifyRegistration($settings, $challenge['challenge'], $clientDataJSON, $attestationObject);
        } catch (Throwable $e) {
            error_log('[passkey] registration failed for "' . $account . '": ' . $e->getMessage());

            return $this->json(['error' => $this->t($request, 'auth.passkey_failed', fallback: 'The passkey could not be created.')], 400);
        }

        if ($passkeys->findPasskey($credential['credentialId']) !== null) {
            return $this->json(['error' => $this->t($request, 'auth.passkey_exists', fallback: 'This passkey is already registered.')], 409);
        }

        $credential['label'] = DeviceName::fromRequest($request);
        if (!$passkeys->addPasskey($account, $credential['credentialId'], $credential)) {
            $exists = $passkeys->findPasskey($credential['credentialId']) !== null;

            return $this->json(['error' => $exists
                ? $this->t($request, 'auth.passkey_exists', fallback: 'This passkey is already registered.')
                : $this->t($request, 'auth.passkey_limit', ['count' => $passkeys->maxPasskeys()], sprintf('You can register at most %d passkeys.', $passkeys->maxPasskeys())),
            ], 409);
        }

        PasskeySetup::clear($request->session());
        $request->session()->flash('success', $this->t($request, 'auth.passkey_created', fallback: 'Your passkey has been added.'));

        $next = $this->bodyString($body, 'next');
        $target = $next === '' ? '/account/passkeys' : SafePath::next($next);
        if (str_starts_with($target, '/account/passkey-setup')) {
            $target = '/';
        }

        return $this->json(['redirect' => $request->basePath . $target], 201);
    }

    public function delete(Request $request): Response
    {
        $account = $this->currentUser($request);
        if ($account === null) {
            return $this->redirect($request->basePath . '/login', 302);
        }

        $passkeys = $this->passkeyAuthenticator();
        $removed = $passkeys?->removePasskey($account, $this->postString($request, 'credential_id')) ?? false;
        if ($removed) {
            error_log(sprintf('[passkey] removed a passkey for "%s" from %s', $account, $request->ip()));
        }
        $request->session()->flash($removed ? 'success' : 'danger', $removed
            ? $this->t($request, 'auth.passkey_deleted', fallback: 'Your passkey has been removed.')
            : $this->t($request, 'auth.passkey_failed', fallback: 'The passkey could not be changed.'));

        return $this->redirect($request->basePath . '/account/passkeys', 303);
    }

    public function loginOptions(Request $request): Response
    {
        $settings = $this->security->isEnabled() ? $this->settings($request) : null;
        $passkeys = $this->passkeyAuthenticator();
        if ($settings === null || $passkeys === null) {
            return $this->json(['error' => $this->t($request, 'auth.passkey_unavailable', fallback: 'Passkeys are not available on this connection.')], 404);
        }

        $body = $request->json();
        $username = strtolower(trim($this->bodyString($body, 'username')));
        $account = preg_match('/^[a-z][a-z0-9_.@-]{0,63}$/', $username) === 1 ? $username : null;

        $allow = [];
        $bound = null;
        if ($account !== null && $this->security->getAccount($account) !== null) {
            foreach ($passkeys->passkeyCredentials($account) as $id => $credential) {
                $binary = Base64Url::decode((string) $id);
                if ($binary !== null) {
                    $allow[] = $binary;
                }
            }
            // A typed username pins the ceremony to that account. Without one the authenticator may pick any passkey.
            $bound = $account;
        }

        try {
            $result = $passkeys->authenticationOptions($settings, $allow);
        } catch (Throwable $e) {
            error_log('[passkey] could not create sign-in options: ' . $e->getMessage());

            return $this->json(['error' => $this->t($request, 'auth.passkey_failed', fallback: 'Passkey sign-in failed.')], 500);
        }

        PasskeyChallenge::put($request->session(), PasskeyChallenge::LOGIN, $result['challenge'], $bound);

        return $this->json($result['options']);
    }

    public function login(Request $request): Response
    {
        $settings = $this->security->isEnabled() ? $this->settings($request) : null;
        $passkeys = $this->passkeyAuthenticator();
        $challenge = PasskeyChallenge::take($request->session(), PasskeyChallenge::LOGIN);
        if ($settings === null || $passkeys === null || $challenge === null) {
            return $this->json(['error' => $this->t($request, 'auth.passkey_expired', fallback: 'The passkey request has expired. Please try again.')], 400);
        }

        $retry = $this->webAuth->passkeyRetryAfter($request);
        if ($retry > 0) {
            return $this->retryResponse($request, $retry);
        }

        $body = $request->json();
        $credentialId = $this->credentialId($body['rawId'] ?? ($body['id'] ?? null));
        $credential = $credentialId === null ? null : $passkeys->findPasskey($credentialId);
        $account = is_array($credential) ? (string) $credential['account'] : null;

        $retry = $this->webAuth->passkeyRetryAfter($request, $account);
        if ($retry > 0) {
            return $this->retryResponse($request, $retry);
        }

        $rawId = $this->bodyString($body, 'rawId');
        if ($rawId === '') {
            $rawId = $this->bodyString($body, 'id');
        }

        $login = $this->security->authenticate(['passkey' => [
            'settings' => $settings,
            'challenge' => $challenge['challenge'],
            'expected_account' => $challenge['account'],
            'rawId' => $rawId,
            'clientDataJSON' => $this->bodyString($body, 'clientDataJSON'),
            'authenticatorData' => $this->bodyString($body, 'authenticatorData'),
            'signature' => $this->bodyString($body, 'signature'),
            'userHandle' => is_string($body['userHandle'] ?? null) ? $body['userHandle'] : null,
        ]]);

        if ($login === null) {
            $this->webAuth->passkeyFailed($request, $account, $credentialId ?? '');

            return $this->json(['error' => $this->t($request, 'auth.passkey_failed', fallback: 'Passkey sign-in failed.')], 401);
        }

        $this->webAuth->passkeySucceeded($request, $login);

        $session = $request->session();
        $this->webAuth->startSession($session, $login);
        $public = $this->security->getPublicAccount($login);
        $fullname = is_array($public) ? ($public['fullname'] ?? null) : null;
        $name = is_string($fullname) && trim($fullname) !== '' ? $fullname : $login;
        $session->flash('success', $this->t($request, 'auth.welcome_back', ['name' => $name], 'Welcome back, ' . $name . '.'));

        $response = $this->json(['redirect' => $request->basePath . SafePath::next($this->bodyString($body, 'next'))]);
        if (($body['remember'] ?? false) === true && ($cookie = $this->webAuth->rememberCookie($request, $login)) !== null) {
            $response->addCookie($cookie);
        }

        return $response;
    }

    private function passkeyAuthenticator(): ?PasskeyAuthenticatorInterface
    {
        return $this->security->passkeyAuthenticator();
    }

    private function currentUser(Request $request): ?string
    {
        $identity = $request->attribute('identity');

        return $identity instanceof Identity && $identity->isUser() ? $identity->accountId : null;
    }

    private function settings(Request $request): ?PasskeySettings
    {
        return $this->passkeyAuthenticator()?->settings($request, $this->appTitle($request));
    }

    private function retryResponse(Request $request, int $retry): Response
    {
        $minutes = (int) ceil($retry / 60);

        return $this->json([
            'error' => $this->t($request, 'auth.too_many_attempts', ['minutes' => $minutes], sprintf('Too many failed attempts. Please wait %d minute(s) before trying again.', $minutes)),
            'retry_after' => $retry,
        ], 429);
    }

    /** @param array<string, mixed> $body */
    private function bodyString(array $body, string $key): string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : '';
    }

    private function postString(Request $request, string $key): string
    {
        return is_string($request->post[$key] ?? null) ? $request->post[$key] : '';
    }

    /** @param mixed $value base64url */
    private function binary(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? Base64Url::decode($value) : null;
    }

    private function credentialId(mixed $value): ?string
    {
        $binary = $this->binary($value);

        return $binary === null ? null : Base64Url::encode($binary);
    }

    private function date(int $timestamp): string
    {
        return $timestamp > 0 ? date('Y-m-d', $timestamp) : '';
    }

    private function view(Request $request): View
    {
        return View::forRequest($this->templateDir, $request);
    }
}
