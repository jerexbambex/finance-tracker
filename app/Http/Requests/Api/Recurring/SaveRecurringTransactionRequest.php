<?php

namespace App\Http\Requests\Api\Recurring;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRecurringTransactionRequest extends FormRequest
{
    public const FREQUENCIES = ['daily', 'weekly', 'biweekly', 'monthly', 'quarterly', 'yearly'];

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
            'accountId' => ['required', 'uuid', Rule::exists('accounts', 'id')->where('user_id', $this->user()->id)],
            'categoryId' => ['nullable', 'uuid', Rule::exists('categories', 'id')->where(fn ($query) => $query->where('user_id', $this->user()->id)->orWhereNull('user_id'))],
            'type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
            'description' => ['required', 'string', 'max:255'],
            'frequency' => ['required', Rule::in(self::FREQUENCIES)],
            'nextDueDate' => ['required', 'date'],
            'isActive' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function recurringData(): array
    {
        $data = [
            'account_id' => $this->validated('accountId'),
            'category_id' => $this->validated('categoryId'),
            'type' => $this->validated('type'),
            'amount' => $this->validated('amount'),
            'description' => $this->validated('description'),
            'frequency' => $this->validated('frequency'),
            'next_due_date' => $this->validated('nextDueDate'),
        ];

        if ($this->has('isActive')) {
            $data['is_active'] = (bool) $this->validated('isActive');
        }

        return $data;
    }
}
