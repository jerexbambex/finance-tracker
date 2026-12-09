<?php

namespace App\Rules;

use App\Models\Category;
use App\Models\Transaction;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A refund is money back on spending, so it is filed under the spending
 * category it takes back from: an income category would make it income.
 * Only checks refunds; other types keep their own rules.
 */
final class RefundCategory implements ValidationRule
{
    public function __construct(private readonly mixed $type) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->type !== 'refund' || $value === null || $value === '') {
            return;
        }

        if (Category::whereKey($value)->value('type') !== Transaction::categoryTypeFor('refund')) {
            $fail('A refund goes back to a spending category.');
        }
    }
}
