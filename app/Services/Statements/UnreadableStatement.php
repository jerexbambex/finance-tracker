<?php

namespace App\Services\Statements;

use RuntimeException;

/**
 * A statement file that can't be turned into rows. The message is shown to
 * the user as-is, so it should say what to do next.
 */
class UnreadableStatement extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }
}
