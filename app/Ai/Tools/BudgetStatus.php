<?php

namespace App\Ai\Tools;

use App\Models\Budget;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class BudgetStatus extends FinanceTool
{
    public function description(): string
    {
        return 'The user’s budgets for a month (default: this month) and the year, with how much has been spent and what is left.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer()->min(2020)->max(2100),
            'month' => $schema->integer()->min(1)->max(12),
        ];
    }

    public function handle(Request $request): string
    {
        $today = now($this->user->timezone ?: config('app.timezone'));
        $year = (int) ($request['year'] ?? $today->year);
        $month = (int) ($request['month'] ?? $today->month);

        $budgets = Budget::where('user_id', $this->user->id)
            ->where('is_active', true)
            ->where('period_year', $year)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('period_type', 'monthly')->where('period_month', $month))
                ->orWhere('period_type', 'yearly'))
            ->with('category:id,name')
            ->get()
            ->map(function (Budget $b) {
                $spent = (float) $b->getSpentAmount();

                return [
                    'id' => $b->id,
                    'category' => $b->category?->name,
                    'period' => $b->period_type,
                    'currency' => $b->currency,
                    'budget' => (float) $b->amount,
                    'spent' => $spent,
                    'left' => round((float) $b->amount - $spent, 2),
                    'percent_used' => $b->amount > 0 ? round($spent / $b->amount * 100) : null,
                ];
            });

        return $this->json(['year' => $year, 'month' => $month, 'budgets' => $budgets]);
    }
}
