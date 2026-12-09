<?php

namespace App\Http\Requests\Api\Accounts;

use App\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
{
    public const TYPES = ['checking', 'savings', 'credit_card', 'investment', 'cash'];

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
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(self::TYPES)],
            // Below zero for an overdraft, or what is owed on a card.
            'openingBalance' => ['nullable', 'numeric', 'decimal:0,2', 'between:-'.SetOpeningBalanceRequest::MAX.','.SetOpeningBalanceRequest::MAX],
            'currency' => ['required', 'string', Rule::enum(Currency::class)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array{name: string, type: string, balance: float, currency: string, description: ?string}
     */
    public function toAccountData(): array
    {
        return [
            'name' => $this->validated('name'),
            'type' => $this->validated('type'),
            'balance' => (float) ($this->validated('openingBalance') ?? 0),
            'currency' => $this->validated('currency'),
            'description' => $this->validated('description'),
        ];
    }
}
