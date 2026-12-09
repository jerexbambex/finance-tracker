<?php

namespace App\Ai\Tools;

use App\Models\Transaction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class SpendingSummary extends FinanceTool
{
    public function description(): string
    {
        return 'Income, spending and spending by category for a date range, per currency. Transfers between the user’s own accounts are left out. Use it for questions like "how much did I spend on food last month".';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->description('First date, YYYY-MM-DD.')->required(),
            'to' => $schema->string()->format('date')->description('Last date, YYYY-MM-DD.')->required(),
        ];
    }

    public function handle(Request $request): string
    {
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);

        $base = fn () => Transaction::where('transactions.user_id', $this->user->id)
            ->whereNull('transactions.transfer_group_id')
            ->whereDate('transactions.transaction_date', '>=', $data['from'])
            ->whereDate('transactions.transaction_date', '<=', $data['to']);

        $totals = $base()->selectRaw('currency, type, sum(amount) as total')->groupBy('currency', 'type')->get();

        // Spent is expenses less refunds; a refund is never income.
        $byCategory = $base()->whereIn('transactions.type', Transaction::SPENDING_TYPES)
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->selectRaw("transactions.currency, coalesce(categories.name, 'Uncategorized') as category, sum(".Transaction::sqlSpent().") as total, sum(case when transactions.type = 'expense' then 1 else 0 end) as n")
            ->groupBy('transactions.currency', 'category')
            ->orderByDesc('total')
            ->get();

        $summary = [];
        foreach ($totals->groupBy('currency') as $currency => $rows) {
            $income = $rows->firstWhere('type', 'income')?->total / 100;
            // Refunds can outweigh the spending: that's nothing spent, not less.
            $spent = max(0, $rows->firstWhere('type', 'expense')?->total - $rows->firstWhere('type', 'refund')?->total) / 100;
            $summary[] = [
                'currency' => $currency,
                'income' => (float) $income,
                'spent' => (float) $spent,
                'net' => (float) $income - (float) $spent,
                'spending_by_category' => $byCategory->where('currency', $currency)->where('total', '>', 0)->values()
                    ->map(fn ($r) => ['category' => $r->category, 'spent' => $r->total / 100, 'transactions' => (int) $r->n]),
            ];
        }

        return $this->json(['from' => $data['from'], 'to' => $data['to'], 'by_currency' => $summary]);
    }
}
