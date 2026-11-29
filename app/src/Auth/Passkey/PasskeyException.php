<?php

declare(strict_types=1);

namespace App\Auth\Passkey;

/** A passkey ceremony failed. The message is for the log, not for the visitor. */
final class PasskeyException extends \RuntimeException
{
}
