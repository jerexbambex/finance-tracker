<?php

namespace App\Http\Requests\Api\Goals;

use App\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGoalRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'targetAmount' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
            'currency' => ['required', 'string', Rule::enum(Currency::class)],
            'targetDate' => ['nullable', 'date'],
            'category' => ['nullable', 'string', 'max:100'],
            // Only on create: progress afterwards comes from contributions.
            'startingAmount' => [$this->isMethod('post') ? 'nullable' : 'prohibited', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function goalData(): array
    {
        return [
            'name' => $this->validated('name'),
            'description' => $this->validated('description'),
            'target_amount' => $this->validated('targetAmount'),
            'currency' => $this->validated('currency'),
            'target_date' => $this->validated('targetDate'),
            'category' => $this->validated('category'),
        ];
    }
}
