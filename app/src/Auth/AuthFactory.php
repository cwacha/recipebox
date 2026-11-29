<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Contract\AuthenticatorInterface;
use App\Auth\Contract\AuthorizerInterface;
use App\Auth\Passkey\PasskeyStore;
use App\Config\JsonFile;
use App\Config\LayeredStore;
use App\I18n\Translator;
use InvalidArgumentException;

/**
 * Builds the security controller from the flattened "auth_*" configuration. Providers are chosen by name
 * from a registry (never by a path or class name taken from a request). Further providers can be registered
 * in the registry in code as name => callable(array $authConfig): provider.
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
            'guest_account' => 'guest',
            'authenticator' => 'default',
            'authorizer' => 'default',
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
    public static function create(array $config, ?Translator $translator = null, ?LoginThrottle $throttle = null, ?PasskeyStore $passkeys = null): SecurityController
    {
        $authenticators = ['default' => static fn (array $auth): AuthenticatorDefault => self::defaultAuthenticator($auth, $translator)]
            + (array) ($config['authenticators'] ?? []);
        $authorizers = ['default' => static fn (array $auth): AuthorizerDefault => self::defaultAuthorizer($auth, $translator)]
            + (array) ($config['authorizers'] ?? []);

        $authenticator = self::provider($authenticators, (string) $config['authenticator'], $config, AuthenticatorInterface::class);
        $authorizer = self::provider($authorizers, (string) $config['authorizer'], $config, AuthorizerInterface::class);

        $security = new SecurityController($authenticator, $authorizer, (bool) $config['enabled'], $throttle, $passkeys);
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

    /** @param array<string, mixed> $config */
    private static function defaultAuthenticator(array $config, ?Translator $translator): AuthenticatorDefault
    {
        $guest = (string) ($config['guest_account'] ?? '');

        return new AuthenticatorDefault(
            self::store('accounts'),
            $guest === '' ? null : $guest,
            new TokenStore(new JsonFile(STATEDIR . '/auth_tokens.json')),
            (int) $config['min_password_length'],
            $config['password_cost'] === null ? null : (int) $config['password_cost'],
            $translator,
        );
    }

    /** @param array<string, mixed> $config */
    private static function defaultAuthorizer(array $config, ?Translator $translator): AuthorizerDefault
    {
        return new AuthorizerDefault(self::store('roles'), self::store('access'), $translator);
    }

    private static function store(string $name): LayeredStore
    {
        return new LayeredStore(
            new JsonFile(DEFAULTSDIR . '/' . $name . '.json'),
            new JsonFile(STATEDIR . '/' . $name . '.json'),
        );
    }

    /**
     * @param  array<string, callable> $registry
     * @param  array<string, mixed>    $config
     * @param  class-string            $contract
     */
    private static function provider(array $registry, string $name, array $config, string $contract): object
    {
        if (!isset($registry[$name])) {
            throw new InvalidArgumentException(sprintf('Unknown provider "%s". Available: %s.', $name, implode(', ', array_keys($registry))));
        }

        $provider = $registry[$name]($config);
        if (!$provider instanceof $contract) {
            throw new InvalidArgumentException(sprintf('Provider "%s" must implement %s.', $name, $contract));
        }

        return $provider;
    }
}
