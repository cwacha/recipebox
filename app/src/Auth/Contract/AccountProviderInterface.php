<?php

declare(strict_types=1);

namespace App\Auth\Contract;

/** The one account store behind all authenticators. */
interface AccountProviderInterface
{
    public function init(): void;

    /**
     * Normalises an account ID and returns the canonical form, or null when rejected.
     *
     * Must only consist of provider specific allowed characters. But typically asks for
     * - ASCI letters and numbers
     * - First character must be letter
     * - No special characters like umlauts etc allowed
     * 
     * Will typically trim whitespaces before and after and lowercase the provded value
     *
     * @param string $id The raw account ID to normalise and validate.
     * @return string|null The canonical lowercase ID, or null when rejected.
     */
    public function normalizeId(string $id): ?string;

    /** @return array<string, mixed>|null */
    public function getAccount(string $accountId): ?array;

    /** @return array<string, array<string, mixed>> */
    public function getAccounts(): array;

    /**
     * Creates or updates an account (fields not given are kept); a null account removes it.
     * The password value, when present, must already be a hash or "!".
     *
     * @param  array<string, mixed>|null $account
     * @throws \App\Auth\Exception\ValidationFailed
     */
    public function setAccount(string $accountId, ?array $account): void;

    /** @throws \App\Exception\StorageFailed */
    public function saveAccounts(): void;
}
