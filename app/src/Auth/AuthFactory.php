<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Passkey\PasskeyStore;
use App\Auth\Passkey\PasskeyVerifierInterface;
use App\Auth\Passkey\ReportUriPasskeyVerifier;
use App\Config\JsonFile;
use App\Config\LayeredStore;
use App\I18n\Translator;
use App\Install\StateMigration;

/**
 * Builds the security controller from the flattened "auth_*" configuration. Exactly one account provider
 * and one authorizer are created; the built-in password, remember-me, guest and passkey authenticators
 * operate on top of them.
 */
final class AuthFactory
{
    /**
     * @param  array<string, mixed> $config the "auth_*" settings without their prefix
     * @return array<string, mixed> with all configuration defaults filled in
     */
    public static function normalize(array $config): array
    {
        $config += [
            'enabled' => true,
            'guest_enabled' => false,
            'session_name' => 'recipebox_session',
            'remember_cookie' => 'recipebox_remember',
            'remember_days' => 30,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => 'auto',
            'min_password_length' => 8,
            'password_cost' => null,
            'max_login_attempts' => 5,
            'lockout_seconds' => 900,
            'passkeys_enabled' => true,
            'passkey_rp_id' => '',
            'passkey_origin' => '',
        ];

        return $config;
    }

    /** @param array<string, mixed> $config normalized "auth" configuration */
    public static function create(
        array $config,
        ?Translator $translator = null,
        ?LoginThrottle $throttle = null,
        ?PasskeyVerifierInterface $passkeyVerifier = null,
    ): SecurityController {
        // Setup the AccountProvider
        $accounts = new AccountProvider(self::store('accounts'), $translator);

        $authenticators = [
            new PasswordAuthenticator(
                $accounts,
                (int) $config['min_password_length'],
                $config['password_cost'] === null ? null : (int) $config['password_cost'],
                $translator,
            ),
            new RememberMeAuthenticator($accounts, new TokenStore(new JsonFile(STATEDIR . '/auth_tokens.json'))),
            new GuestAuthenticator($accounts, (bool) ($config['guest_enabled'] ?? false)),
        ];

        // Add PassKey authenticator if enabled
        if ((bool) ($config['passkeys_enabled'] ?? false)) {
            $authenticators[] = new PasskeyAuthenticator(
                $accounts,
                new PasskeyStore(new JsonFile(STATEDIR . '/passkeys.json')),
                $passkeyVerifier ?? new ReportUriPasskeyVerifier(),
                $config,
            );
        }

        // Setup the Authorizer
        $authorizer = new AuthorizerDefault(self::store('roles'), self::store('access'), $translator);

        $security = new SecurityController($accounts, $authenticators, $authorizer, (bool) $config['enabled'], $throttle);
        $security->init();

        return $security;
    }

    /**
     * The login throttle, shared by the security controller (which lifts the lockout on a password reset)
     * and the web layer (which records failures).
     *
     * @param array<string, mixed> $config normalized "auth" configuration
     */
    public static function throttle(array $config): LoginThrottle
    {
        return new LoginThrottle(new JsonFile(STATEDIR . '/login_attempts.json'), (int) $config['lockout_seconds']);
    }

    private static function store(string $name): LayeredStore
    {
        // Accounts, roles and the access table are configuration-like local data. They live next
        // to config/config.php so recipe storage (var/lib) can never collide with them.
        $local = CONFDIR . '/' . $name . '.json';
        StateMigration::move(STATEDIR . '/' . $name . '.json', $local);

        return new LayeredStore(
            new JsonFile(DEFAULTSDIR . '/' . $name . '.json'),
            new JsonFile($local),
        );
    }
}
