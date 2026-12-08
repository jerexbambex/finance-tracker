<?php

namespace App\Ai\Tools;

use App\Models\Budget;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Tools\Request;

/** Sets a monthly or yearly budget for an expense category, once the user approves. */
class CreateBudget extends FinanceTool implements Approvable
{
    use InteractsWithApprovals;

    public function description(): string
    {
        return 'Create a monthly or yearly budget for an expense category, in the user’s base currency. The user must approve before it is saved. Fails if that category already has a budget for the period.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'category_id' => $schema->string()->required(),
            'amount' => $schema->number()->min(0.01)->required(),
            'period' => $schema->string()->enum(['monthly', 'yearly'])->required(),
            'year' => $schema->integer()->min(2020)->max(2100)->description('Defaults to this year.'),
            'month' => $schema->integer()->min(1)->max(12)->description('For monthly budgets; defaults to this month.'),
        ];
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        [$year, $month] = $this->period($request);
        $category = $this->usableCategory($request['category_id'] ?? null);

        return Approval::required(sprintf(
            'Set a %s budget of %s %s for %s (%s).',
            $request['period'] ?? 'monthly',
            $this->user->base_currency,
            number_format((float) ($request['amount'] ?? 0), 2),
            $category?->name ?? 'an unknown category',
            ($request['period'] ?? 'monthly') === 'yearly' ? $year : now()->setDate($year, $month, 1)->format('F Y'),
        ));
    }

    public function handle(Request $request): string
    {
        $data = $request->validate([
            'category_id' => 'required|string',
            'amount' => 'required|numeric|min:0.01|max:999999999',
            'period' => 'required|in:monthly,yearly',
        ]);
        [$year, $month] = $this->period($request);

        $category = $this->usableCategory($data['category_id']);
        if (! $category || $category->type !== 'expense') {
            return 'Not saved: budgets need an expense category. Call ListCategories with type expense.';
        }

        $month = $data['period'] === 'monthly' ? $month : null;
        $exists = Budget::where('user_id', $this->user->id)->where('category_id', $category->id)
            ->where('period_type', $data['period'])->where('period_year', $year)->where('period_month', $month)->exists();
        if ($exists) {
            return "Not saved: {$category->name} already has a {$data['period']} budget for that period.";
        }

        $budget = $this->user->budgets()->create([
            'category_id' => $category->id,
            'amount' => $data['amount'],
            'currency' => $this->user->base_currency,
            'period_type' => $data['period'],
            'period_year' => $year,
            'period_month' => $month,
            'is_active' => true,
        ]);

        return $this->json(['saved' => true, 'id' => $budget->id]);
    }

    /** @return array{int, int} */
    private function period(Request $request): array
    {
        $today = now($this->user->timezone ?: config('app.timezone'));

        return [(int) ($request['year'] ?? $today->year), (int) ($request['month'] ?? $today->month)];
    }
}
