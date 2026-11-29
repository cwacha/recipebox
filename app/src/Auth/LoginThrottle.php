<?php

declare(strict_types=1);

namespace App\Auth;

use App\Config\JsonFile;

/** Slows down password guessing: too many failures for a key lock it for a while. */
final class LoginThrottle
{
    public function __construct(
        private readonly JsonFile $file,
        private readonly int $window = 900,
    ) {
    }

    /** @return int seconds until the key may try again, 0 if it is not locked */
    public function retryAfter(string $key): int
    {
        $entry = $this->file->read()[$this->hash($key)] ?? null;

        return is_array($entry) ? max(0, (int) ($entry['locked_until'] ?? 0) - time()) : 0;
    }

    /** @param string|null $accountId the account the failure belongs to, so a password reset can lift its lockout */
    public function fail(string $key, int $limit, ?string $accountId = null): void
    {
        $id = $this->hash($key);
        $now = time();
        $account = $accountId === null ? null : $this->accountHash($accountId);

        $this->file->modify(function (array $entries) use ($id, $limit, $now, $account): array {
            $entries = array_filter($entries, static fn (mixed $e): bool => is_array($e) && (int) ($e['expires'] ?? 0) > $now);
            $entry = $entries[$id] ?? ['count' => 0];
            $count = (int) $entry['count'] + 1;
            $entries[$id] = [
                'count' => $count,
                'locked_until' => $count >= $limit ? $now + $this->window : 0,
                'expires' => $now + $this->window,
            ];
            if ($account !== null) {
                $entries[$id]['account'] = $account;
            }

            return $entries;
        });
    }

    public function clear(string $key): void
    {
        $id = $this->hash($key);
        if (!isset($this->file->read()[$id])) {
            return;
        }

        $this->file->modify(static function (array $entries) use ($id): array {
            unset($entries[$id]);

            return $entries;
        });
    }

    /**
     * Forgets every failure of the account, whatever address it came from. A password reset is the way back in
     * for somebody who is locked out, so it also lifts the lockout. The limit per address stays, as it is not
     * about this account alone.
     */
    public function clearAccount(string $accountId): void
    {
        $account = $this->accountHash($accountId);
        $belongs = static fn (mixed $entry): bool => is_array($entry) && ($entry['account'] ?? null) === $account;
        if (array_filter($this->file->read(), $belongs) === []) {
            return;
        }

        $this->file->modify(static function (array $entries) use ($belongs): array {
            return array_filter($entries, static fn (mixed $entry): bool => !$belongs($entry));
        });
    }

    private function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    private function accountHash(string $accountId): string
    {
        return $this->hash('account:' . strtolower(trim($accountId)));
    }
}
