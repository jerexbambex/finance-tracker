<?php

namespace App\Http\Requests\Api\Accounts;

use Illuminate\Foundation\Http\FormRequest;

/**
 * An account's opening balance: signed (below zero for an overdraft or a
 * card balance owed), 0 to remove it, and the day it was the balance at
 * the end of.
 */
class SetOpeningBalanceRequest extends FormRequest
{
    public const MAX = 999999999999;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'between:-'.self::MAX.','.self::MAX],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
