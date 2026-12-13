<?php

namespace App\Http\Requests\Api\Onboarding;

use App\Currency;
use App\Models\OnboardingAnswers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveOnboardingAnswersRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(OnboardingAnswers::STATUSES)],
            'currency' => ['nullable', 'string', Rule::enum(Currency::class)],
            'monthlyIncome' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'topExpense' => ['nullable', 'string', 'max:100'],
            'goal' => ['nullable', 'string', 'max:100'],
            'goalAmount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'notifications' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The whole record: a field left out is cleared.
     *
     * @return array<string, mixed>
     */
    public function answers(): array
    {
        return [
            'status' => $this->validated('status'),
            'currency' => $this->validated('currency'),
            'monthly_income' => $this->validated('monthlyIncome'),
            'top_expense' => $this->validated('topExpense'),
            'goal' => $this->validated('goal'),
            'goal_amount' => $this->validated('goalAmount'),
            'notifications' => $this->validated('notifications'),
        ];
    }
}
