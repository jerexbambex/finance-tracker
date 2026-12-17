<?php

namespace App\Services\Receipts;

use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * A receipt that can't be turned into a draft. The message is shown to the
 * user as-is. $usage is set when Claude was paid for the attempt, so it is
 * still recorded against the user's allowance.
 *
 * @phpstan-type Usage array{model: string, input_tokens: int, output_tokens: int}
 */
class UnreadableReceipt extends RuntimeException
{
    /**
     * @param  Usage|null  $usage
     */
    public function __construct(string $message, public readonly ?array $usage = null, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    /** A 422 on "receipt"; a plan limit also names itself under "plan", so the client can offer the plans. */
    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages(array_filter([
            'receipt' => $this->getMessage(),
            'plan' => in_array($this->reason, ['plan_receipts', 'plan_budget', 'paused'], true) ? $this->reason : null,
        ]));
    }
}
