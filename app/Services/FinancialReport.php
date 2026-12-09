<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use App\Support\Percentages;

/** The reports page's figures, shared by the web page, its PDF and the mobile API. */
class FinancialReport
{
    /**
     * The full report for a user over a date range: spending by category
     * and account, totals and daily average per currency, the last 12
     * months' trend, and this year against last.
     *
     * @return array<string, mixed>
     */
    public function for(User $user, string $startDate, string $endDate): array
    {
        // Load spending (expenses and refunds) once for reuse (account spending below)
        $expenseTransactions = $user->transactions()
            ->whereIn('type', Transaction::SPENDING_TYPES)
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->with(['category', 'account'])
            ->get();

        // Category spending — split-aware (split parents expanded into their parts)
        $spendRows = Transaction::spendByCategory($user->id, $startDate, $endDate);
        // Shares of each currency's spending, adding up to exactly 100%.
        $percentages = [];
        foreach ($spendRows->groupBy('currency', preserveKeys: true) as $rows) {
            $percentages += Percentages::of($rows->map(fn ($row) => (float) $row->amount)->all());
        }

        $categorySpending = $spendRows->map(fn ($row, $index) => [
            'category' => $row->name,
            'amount' => $row->amount,
            'count' => $row->count,
            'percentage' => $percentages[$index],
            'currency' => $row->currency,
        ])->sortByDesc('amount')->values();

        // Monthly trends (last 12 months) — one query instead of 12
        $monthlyRaw = $user->transactions()
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('transactions.transaction_date', '>=', now()->startOfMonth()->subMonths(11))
            ->whereIn('transactions.type', ['income', ...Transaction::SPENDING_TYPES])
            // SUBSTR(date, 1, 7) -> 'YYYY-MM' is portable across MySQL and SQLite.
            ->selectRaw('transactions.type, accounts.currency, SUBSTR(transactions.transaction_date, 1, 7) as ym, SUM(transactions.amount) as total')
            ->groupBy('transactions.type', 'accounts.currency', 'ym')
            ->get()
            ->groupBy('ym');

        $monthlyTrends = collect();
        for ($i = 11; $i >= 0; $i--) {
            $date = now()->startOfMonth()->subMonths($i);
            $key = $date->year.'-'.str_pad($date->month, 2, '0', STR_PAD_LEFT);
            $rows = $monthlyRaw->get($key, collect());

            $income = [];
            $expense = [];
            foreach ($rows as $row) {
                if ($row->type === 'income') {
                    $income[$row->currency] = ($income[$row->currency] ?? 0) + $row->total / 100;
                } else {
                    // A refund takes back spending; it isn't income.
                    $sign = $row->type === 'refund' ? -1 : 1;
                    $expense[$row->currency] = ($expense[$row->currency] ?? 0) + $sign * $row->total / 100;
                }
            }

            // Refunds can outweigh a month's spending: that's nothing spent, not less.
            $expense = array_map(fn ($v) => max(0, $v), $expense);

            $net = [];
            foreach (array_unique(array_merge(array_keys($income), array_keys($expense))) as $cur) {
                $net[$cur] = ($income[$cur] ?? 0) - ($expense[$cur] ?? 0);
            }

            $monthlyTrends->push([
                'month' => $date->format('M Y'),
                'income' => $income,
                'expense' => $expense,
                'net' => $net,
            ]);
        }

        // Totals by currency for the selected date range
        $totalIncomeByCurrency = $user->transactions()
            ->where('transactions.type', 'income')
            ->whereBetween('transactions.transaction_date', [$startDate, $endDate])
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->selectRaw('accounts.currency, SUM(transactions.amount) as total')
            ->groupBy('accounts.currency')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->currency => $r->total / 100]);

        $totalExpenseByCurrency = $user->transactions()
            ->whereIn('transactions.type', Transaction::SPENDING_TYPES)
            ->whereBetween('transactions.transaction_date', [$startDate, $endDate])
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->selectRaw('accounts.currency, SUM('.Transaction::sqlSpent().') as total')
            ->groupBy('accounts.currency')
            ->get()
            // Refunds can outweigh a period's spending: that's nothing spent, not less.
            ->mapWithKeys(fn ($r) => [$r->currency => max(0, $r->total) / 100]);

        $days = max(1, now()->parse($startDate)->diffInDays(now()->parse($endDate)) + 1);
        $avgDailySpendingByCurrency = $totalExpenseByCurrency->map(fn ($total) => $total / $days);

        // Spending by account (each account has one currency)
        $accountSpending = $expenseTransactions
            ->groupBy('account_id')
            ->map(function ($txns) {
                $account = $txns->first()->account;

                return [
                    'account' => $account?->name ?? 'Unknown',
                    'amount' => $txns->sum(fn ($t) => $t->type === 'refund' ? -$t->amount : $t->amount),
                    'currency' => $account?->currency ?? 'USD',
                ];
            })
            ->filter(fn ($row) => $row['amount'] > 0)
            ->sortByDesc('amount')
            ->values();

        // Year-over-year — one query instead of 24
        $currentYear = now()->year;
        $previousYear = $currentYear - 1;

        $yoyRaw = $user->transactions()
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('transactions.transaction_date', '>=', "{$previousYear}-01-01")
            ->where('transactions.transaction_date', '<=', "{$currentYear}-12-31")
            ->whereIn('transactions.type', Transaction::SPENDING_TYPES)
            ->selectRaw('SUBSTR(transactions.transaction_date, 1, 7) as ym, accounts.currency, SUM('.Transaction::sqlSpent().') as total')
            ->groupBy('ym', 'accounts.currency')
            ->get()
            ->groupBy('ym');

        $yoyComparison = collect();
        for ($month = 1; $month <= 12; $month++) {
            $currentAmounts = collect($yoyRaw->get(sprintf('%d-%02d', $currentYear, $month), collect()))
                ->mapWithKeys(fn ($r) => [$r->currency => max(0, $r->total) / 100]);

            $previousAmounts = collect($yoyRaw->get(sprintf('%d-%02d', $previousYear, $month), collect()))
                ->mapWithKeys(fn ($r) => [$r->currency => max(0, $r->total) / 100]);

            $change = collect($currentAmounts->keys())->merge($previousAmounts->keys())->unique()
                ->mapWithKeys(function ($cur) use ($currentAmounts, $previousAmounts) {
                    $curr = $currentAmounts[$cur] ?? 0;
                    $prev = $previousAmounts[$cur] ?? 0;

                    return [$cur => $prev > 0 ? (($curr - $prev) / $prev) * 100 : 0];
                })->all();

            $yoyComparison->push([
                'month' => date('M', mktime(0, 0, 0, $month, 1)),
                'currentYear' => $currentAmounts->all(),
                'previousYear' => $previousAmounts->all(),
                'change' => $change,
            ]);
        }

        return [
            'categorySpending' => $categorySpending,
            'monthlyTrends' => $monthlyTrends,
            'totalIncomeByCurrency' => $totalIncomeByCurrency,
            'totalExpenseByCurrency' => $totalExpenseByCurrency,
            'avgDailySpendingByCurrency' => $avgDailySpendingByCurrency,
            'accountSpending' => $accountSpending,
            'yoyComparison' => $yoyComparison,
        ];
    }
}
