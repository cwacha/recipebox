<?php

declare(strict_types=1);

namespace App\Auth\Contract;

/** Password hashing/verification is an optional capability of the password authenticator. */
interface PasswordManagementInterface
{
    /** Returns "!" or an existing hash unchanged; otherwise validates and hashes the password. */
    public function hashPassword(string $password): string;

    /** Verifies a password and returns <code>true</code> if correct. Typically used to re-verify passwords
     * after authenication has already happened (e.g. when changing password and user is asked
     * to provide the old password).
     */
    public function verifyPassword(string $accountId, string $password): bool;

    /** Whether the account exists and has a usable password (the password "!" means it never can). */
    public function canSignIn(string $accountId): bool;

    /** A fingerprint that changes when the password changes; sessions use it to end after a password change. */
    public function passwordVersion(string $accountId): ?string;

    /** True while the shipped administrator still has the shipped password. */
    public function usesDefaultPassword(string $accountId): bool;
}
