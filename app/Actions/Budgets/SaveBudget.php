<?php

namespace App\Actions\Budgets;

use App\Models\Budget;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Creates or edits a budget: one per category and period. A monthly budget
 * with no period given is for this month; a yearly one for this year.
 */
class SaveBudget
{
    /**
     * @param  array{category_id: string, amount: mixed, currency: string, period_type: string, period_year?: ?int, period_month?: ?int, auto_rollover?: bool}  $data
     * @param  string  $errorKey  The field a duplicate is reported against.
     */
    public function handle(User $user, array $data, ?Budget $budget = null, string $errorKey = 'category_id'): Budget
    {
        $data['period_year'] ??= now()->year;
        $data['period_month'] = $data['period_type'] === 'monthly' ? ($data['period_month'] ?? now()->month) : null;

        $duplicate = $user->budgets()
            ->where('category_id', $data['category_id'])
            ->where('period_type', $data['period_type'])
            ->where('period_year', $data['period_year'])
            ->where('period_month', $data['period_month'])
            ->when($budget, fn ($query) => $query->whereKeyNot($budget->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([$errorKey => 'A budget already exists for this category and period.']);
        }

        if ($budget === null) {
            return $user->budgets()->create($data);
        }

        $budget->update($data);

        return $budget;
    }
}
