<?php

namespace App\Services\Statements;

use RuntimeException;

/**
 * A statement file that can't be turned into rows. The message is shown to
 * the user as-is, so it should say what to do next.
 */
class UnreadableStatement extends RuntimeException
{
    /** @var list<array{model: string, input_tokens: int, output_tokens: int}> the model calls paid for before it failed */
    public array $reads = [];

    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    /** @param  list<array{model: string, input_tokens: int, output_tokens: int}>  $reads */
    public function withReads(array $reads): self
    {
        $this->reads = $reads;

        return $this;
    }
}
