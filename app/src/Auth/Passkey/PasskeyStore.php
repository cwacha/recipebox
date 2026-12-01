<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

use App\Config\JsonFile;

/**
 * Public keys of the passkeys registered for each account. Kept separate from the account record because
 * passwords and account data are rewritten as a whole. The file is written atomically with mode 0600 and
 * contains no secret: a WebAuthn credential is only a public key, a credential ID and a signature counter.
 */
final class PasskeyStore
{
    public const MAX_PER_ACCOUNT = 10;
    public const MAX_LABEL_LENGTH = 60;

    public function __construct(private readonly JsonFile $file)
    {
    }

    /** @return array<string, mixed> credential ID (base64url) => credential */
    public function credentials(string $accountId): array
    {
        $accounts = $this->file->read()['accounts'] ?? [];
        $account = is_array($accounts) ? ($accounts[$accountId] ?? null) : null;
        $credentials = is_array($account) ? ($account['credentials'] ?? []) : [];

        return is_array($credentials) ? $credentials : [];
    }

    /** @return list<string> credential IDs in base64url */
    public function credentialIds(string $accountId): array
    {
        return array_values(array_map('strval', array_keys($this->credentials($accountId))));
    }

    public function hasCredentials(string $accountId): bool
    {
        return $this->credentials($accountId) !== [];
    }

    /** Whether any account on this installation has registered a passkey. */
    public function hasAnyCredentials(): bool
    {
        $accounts = $this->file->read()['accounts'] ?? [];
        if (!is_array($accounts)) {
            return false;
        }

        foreach ($accounts as $account) {
            if (is_array($account) && is_array($account['credentials'] ?? null) && $account['credentials'] !== []) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed>|null the credential including "account" and "credentialId" */
    public function find(string $credentialId): ?array
    {
        $accounts = $this->file->read()['accounts'] ?? [];
        if (!is_array($accounts)) {
            return null;
        }

        foreach ($accounts as $accountId => $account) {
            $credentials = is_array($account) && is_array($account['credentials'] ?? null) ? $account['credentials'] : [];
            $credential = $credentials[$credentialId] ?? null;
            if (is_array($credential)) {
                return ['account' => (string) $accountId, 'credentialId' => $credentialId] + $credential;
            }
        }

        return null;
    }

    public function handle(string $accountId): ?string
    {
        $accounts = $this->file->read()['accounts'] ?? [];
        $account = is_array($accounts) ? ($accounts[$accountId] ?? null) : null;
        $handle = is_array($account) ? ($account['handle'] ?? null) : null;

        return is_string($handle) && $handle !== '' ? $handle : null;
    }

    /** Returns the stable user handle, creating it the first time the account registers a passkey. */
    public function ensureHandle(string $accountId): string
    {
        $handle = $this->handle($accountId);
        if ($handle !== null) {
            return $handle;
        }

        $handle = Base64Url::encode(random_bytes(32));
        $this->file->modify(static function (array $data) use ($accountId, $handle): array {
            $data['accounts'] = is_array($data['accounts'] ?? null) ? $data['accounts'] : [];
            $data['accounts'][$accountId] = is_array($data['accounts'][$accountId] ?? null) ? $data['accounts'][$accountId] : [];
            $data['accounts'][$accountId]['handle'] = $handle;

            return $data;
        });

        return $handle;
    }

    /** @return string|null the account the handle belongs to */
    public function accountForHandle(string $handle): ?string
    {
        $accounts = $this->file->read()['accounts'] ?? [];
        if (!is_array($accounts)) {
            return null;
        }

        foreach ($accounts as $accountId => $account) {
            if (is_array($account) && ($account['handle'] ?? null) === $handle) {
                return (string) $accountId;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $credential publicKey, signCount, aaguid, backupEligible, backedUp, label
     * @return bool false when the credential ID is already registered or the account has too many passkeys
     */
    public function add(string $accountId, string $credentialId, array $credential): bool
    {
        $added = false;

        $this->file->modify(static function (array $data) use ($accountId, $credentialId, $credential, &$added): array {
            $data['accounts'] = is_array($data['accounts'] ?? null) ? $data['accounts'] : [];

            // A credential belongs to exactly one account; never move it to another one.
            foreach ($data['accounts'] as $account) {
                $credentials = is_array($account) && is_array($account['credentials'] ?? null) ? $account['credentials'] : [];
                if (isset($credentials[$credentialId])) {
                    return $data;
                }
            }

            $data['accounts'][$accountId] = is_array($data['accounts'][$accountId] ?? null) ? $data['accounts'][$accountId] : [];
            $credentials = is_array($data['accounts'][$accountId]['credentials'] ?? null) ? $data['accounts'][$accountId]['credentials'] : [];
            if (count($credentials) >= self::MAX_PER_ACCOUNT) {
                return $data;
            }

            $credentials[$credentialId] = [
                'publicKey' => (string) ($credential['publicKey'] ?? ''),
                'signCount' => max(0, (int) ($credential['signCount'] ?? 0)),
                'aaguid' => (string) ($credential['aaguid'] ?? ''),
                'label' => self::label((string) ($credential['label'] ?? '')),
                'created' => time(),
                'lastUsed' => 0,
                'backupEligible' => (bool) ($credential['backupEligible'] ?? false),
                'backedUp' => (bool) ($credential['backedUp'] ?? false),
            ];
            $data['accounts'][$accountId]['credentials'] = $credentials;
            $added = true;

            return $data;
        });

        return $added;
    }

    public function remove(string $accountId, string $credentialId): bool
    {
        $removed = false;

        $this->file->modify(static function (array $data) use ($accountId, $credentialId, &$removed): array {
            $account = $data['accounts'][$accountId] ?? null;
            if (is_array($account) && is_array($account['credentials'] ?? null) && isset($account['credentials'][$credentialId])) {
                unset($data['accounts'][$accountId]['credentials'][$credentialId]);
                $removed = true;
            }

            return $data;
        });

        return $removed;
    }

    public function touch(string $accountId, string $credentialId, int $signCount, int $time): void
    {
        $this->file->modify(static function (array $data) use ($accountId, $credentialId, $signCount, $time): array {
            $account = $data['accounts'][$accountId] ?? null;
            if (is_array($account) && is_array($account['credentials'] ?? null) && isset($account['credentials'][$credentialId])) {
                $data['accounts'][$accountId]['credentials'][$credentialId]['signCount'] = max(0, $signCount);
                $data['accounts'][$accountId]['credentials'][$credentialId]['lastUsed'] = $time;
            }

            return $data;
        });
    }

    public function removeAccount(string $accountId): void
    {
        $this->file->modify(static function (array $data) use ($accountId): array {
            unset($data['accounts'][$accountId]);

            return $data;
        });
    }

    public static function label(string $label): string
    {
        $label = trim((string) preg_replace('/[\x00-\x1f\x7f]/', '', $label));
        if ($label === '') {
            return 'Passkey';
        }

        return mb_substr($label, 0, self::MAX_LABEL_LENGTH);
    }
}
