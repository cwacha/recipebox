<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Contract\AccountProviderInterface;
use App\Auth\Exception\ValidationFailed;
use App\Config\LayeredStore;
use App\I18n\Translator;

/**
 * Account records from built-in defaults plus local changes. Passwords are stored as hashes; the password "!"
 * marks an account that can never sign in (e.g. the shipped guest account).
 */
final class AccountProvider implements AccountProviderInterface
{
    public function __construct(
        private readonly LayeredStore $store,
        private readonly ?Translator $translator = null,
    ) {
    }

    public function init(): void
    {
        $this->store->load();
    }

    public function normalizeId(string $id): ?string
    {
        $id = strtolower(trim($id));

        return preg_match('/^[a-z][a-z0-9_.@-]{0,63}$/', $id) === 1 ? $id : null;
    }

    public function getAccount(string $accountId): ?array
    {
        $id = $this->normalizeId($accountId);
        $account = $id === null ? null : $this->store->get($id);

        return is_array($account) ? ['id' => $id] + $account : null;
    }

    public function getAccounts(): array
    {
        $accounts = [];
        foreach ($this->store->all() as $id => $account) {
            if (is_array($account)) {
                $accounts[(string) $id] = ['id' => (string) $id] + $account;
            }
        }
        ksort($accounts);

        return $accounts;
    }

    public function setAccount(string $accountId, ?array $account): void
    {
        $id = $this->normalizeId($accountId);
        if ($id === null) {
            throw new ValidationFailed(['id' => $this->t('auth.id_invalid', fallback: 'Use 1 to 64 lowercase letters, digits or . _ @ - and start with a letter.')]);
        }

        if ($account === null) {
            $this->store->remove($id);

            return;
        }

        $existing = $this->store->get($id);
        $existing = is_array($existing) ? $existing : [];
        $errors = [];

        $fullname = trim((string) ($account['fullname'] ?? $existing['fullname'] ?? ''));
        if (mb_strlen($fullname) > 100) {
            $errors['fullname'] = $this->t('auth.name_too_long', ['max' => 100], 'The name is too long (max 100 characters).');
        }

        $email = trim((string) ($account['email'] ?? $existing['email'] ?? ''));
        if ($email !== '' && (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $errors['email'] = $this->t('auth.email_invalid', fallback: 'This is not a valid email address.');
        }

        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }

        $password = (string) ($existing['password'] ?? '!');
        if (array_key_exists('password', $account)) {
            $password = (string) $account['password'];
        }

        $this->store->set($id, ['password' => $password, 'fullname' => $fullname, 'email' => $email]);
    }

    public function saveAccounts(): void
    {
        $this->store->save();
    }

    /** @param array<string, scalar|null> $params */
    private function t(string $key, array $params = [], ?string $fallback = null): string
    {
        return $this->translator?->t($key, $params, $fallback) ?? ($fallback ?? $key);
    }
}
