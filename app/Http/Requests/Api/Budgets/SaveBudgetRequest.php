<?php

namespace App\Http\Requests\Api\Budgets;

use App\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBudgetRequest extends FormRequest
{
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
            'categoryId' => ['required', 'uuid', Rule::exists('categories', 'id')->where(fn ($query) => $query->where('user_id', $this->user()->id)->orWhereNull('user_id'))],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
            'currency' => ['required', 'string', Rule::enum(Currency::class)],
            'periodType' => ['required', Rule::in(['monthly', 'yearly'])],
            'periodYear' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'periodMonth' => ['nullable', 'integer', 'min:1', 'max:12'],
            'autoRollover' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function budgetData(): array
    {
        return [
            'category_id' => $this->validated('categoryId'),
            'amount' => $this->validated('amount'),
            'currency' => $this->validated('currency'),
            'period_type' => $this->validated('periodType'),
            'period_year' => $this->validated('periodYear'),
            'period_month' => $this->validated('periodMonth'),
            'auto_rollover' => (bool) $this->validated('autoRollover', false),
        ];
    }
}
