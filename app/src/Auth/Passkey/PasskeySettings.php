<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

use App\Http\Request;

/**
 * The relying party a WebAuthn ceremony runs against. passkeys_enabled turns the feature off; the RP ID and
 * origin normally come from the request, and can be pinned for reverse proxies and other unusual setups.
 */
final class PasskeySettings
{
    private function __construct(
        public readonly string $rpId,
        public readonly string $origin,
        public readonly string $rpName,
    ) {
    }

    /** @param array<string, mixed> $config the normalized "auth" settings (without the auth_ prefix) */
    public static function fromRequest(array $config, Request $request, string $rpName): ?self
    {
        if (!(bool) ($config['passkeys_enabled'] ?? true)) {
            return null;
        }

        $origin = trim((string) ($config['passkey_origin'] ?? ''));
        $rpId = strtolower(trim((string) ($config['passkey_rp_id'] ?? '')));

        if ($origin === '') {
            $host = strtolower(trim((string) (
                $request->header('host')
                ?? $request->server['HTTP_HOST']
                ?? $request->server['SERVER_NAME']
                ?? ''
            )));
            if (!self::validHost($host)) {
                return null;
            }
            $scheme = $request->isSecure() ? 'https' : 'http';
            if ($scheme === 'http' && !self::isLocalhost($host)) {
                return null; // WebAuthn needs a secure context; plain HTTP only works on localhost
            }
            $origin = $scheme . '://' . $host;
        }

        $parts = parse_url($origin);
        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        if (!in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/')
        ) {
            return null;
        }
        if ($scheme === 'http' && !self::isLocalhost($host)) {
            return null;
        }

        $origin = $scheme . '://' . ($host === 'localhost' ? 'localhost' : $host);
        if ($port !== null && !(($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80))) {
            $origin .= ':' . $port;
        }

        if ($rpId === '') {
            $rpId = $host;
        }
        if (!self::validRpId($rpId)) {
            return null;
        }

        // The RP ID must be the origin's host or a registrable parent domain of it.
        if (strcasecmp($host, $rpId) !== 0 && !str_ends_with($host, '.' . $rpId)) {
            return null;
        }

        return new self($rpId, $origin, $rpName);
    }

    private static function validRpId(string $rpId): bool
    {
        if ($rpId === '' || strlen($rpId) > 253 || filter_var($rpId, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $rpId) === 1;
    }

    private static function validHost(string $host): bool
    {
        if ($host === '' || strlen($host) > 260) {
            return false;
        }
        if (preg_match('/^([a-z0-9.-]+)(?::(\d{1,5}))?$/i', $host, $m) !== 1) {
            return false;
        }
        if (isset($m[2]) && (int) $m[2] > 65535) {
            return false;
        }

        return true;
    }

    private static function isLocalhost(string $host): bool
    {
        $host = strtolower((string) preg_replace('/:\d+$/', '', $host));

        return $host === 'localhost';
    }
}
