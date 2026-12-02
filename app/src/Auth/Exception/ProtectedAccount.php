<?php

declare(strict_types=1);

namespace App\Auth\Exception;

use RuntimeException;

/** An account that must always exist was about to be deleted. */
final class ProtectedAccount extends RuntimeException
{
    public function __construct(public readonly string $accountId)
    {
        parent::__construct(sprintf('The account "%s" cannot be deleted.', $accountId));
    }
}
