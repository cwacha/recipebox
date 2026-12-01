<?php

declare(strict_types=1);

namespace App\Auth\Contract;

interface AuthenticatorInterface
{
    public function init(): void;

    /**
     * Whether this authenticator is responsible for the credentials in this request. A supported request that
     * cannot be authenticated aborts the whole authentication (fail closed); it is not a fall-through.
     *
     * @param array<string, mixed> $request
     */
    public function supports(array $request): bool;

    /**
     * Return the account ID on success, otherwise null. Only called when supports() is true.
     *
     * @param array<string, mixed> $request
     */
    public function authenticate(array $request): ?string;
}
