<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use App\Services\Income\IncomeBasis;
use Illuminate\Support\Carbon;

/**
 * Everything the dashboard shows, for the web page and the mobile API:
 * balances and net worth, income/expense for a range against the period
 * before it, top categories, a six-month trend with scheduled bills, budgets,
 * goals, reminders and subscriptions.
 */
class DashboardSummary
{
    public const RANGES = ['this-month', 'last-30', '6-months'];

    public function __construct(
        private CurrencyConverter $converter,
        private OnboardingChecklist $onboarding,
        private SafeToSpend $safeToSpend,
        private IncomeBasis $incomeBasis,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, ?string $range = null): array
    {

        $accounts = $user->accounts()->where('is_active', true)->get();
        $balancesByCurrency = $accounts->groupBy('currency')->map(fn ($accts) => $accts->sum('balance'));

        $baseCurrency = $user->base_currency ?: 'USD';
        $netWorth = $this->converter->sumTo($balancesByCurrency->all(), $baseCurrency);

        $recentTransactions = $user->transactions()
            ->with(['account', 'category'])
            ->latest('transaction_date')
            ->take(10)
            ->get();

        $range = in_array($range, self::RANGES, true) ? $range : 'this-month';
        [$from, $to, $prevFrom, $prevTo] = $this->periodBounds($range);

        // Spending is expenses less refunds; income never includes refunds.
        $sumByCurrency = fn (string $type, Carbon $start, Carbon $end) => $user->transactions()
            ->whereIn('transactions.type', $type === 'expense' ? Transaction::SPENDING_TYPES : [$type])
            ->whereBetween('transaction_date', [$start, $end])
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->selectRaw('accounts.currency, SUM('.Transaction::sqlSpent().') as total')
            ->groupBy('accounts.currency')
            ->get()
            // Refunds can outweigh a period's spending: that's nothing spent, not less.
            ->mapWithKeys(fn ($item) => [$item->currency => max(0, $item->total) / 100]);

        $incomeByCurrency = $sumByCurrency('income', $from, $to);
        $expensesByCurrency = $sumByCurrency('expense', $from, $to);
        $previousIncomeByCurrency = $sumByCurrency('income', $prevFrom, $prevTo);
        $previousExpensesByCurrency = $sumByCurrency('expense', $prevFrom, $prevTo);

        // Split-aware category spending for the selected period (top 5, excludes uncategorized)
        $categorySpending = Transaction::spendByCategory($user->id, $from, $to)
            ->filter(fn ($row) => $row->category_id !== null)
            ->sortByDesc('amount')
            ->take(5)
            ->map(fn ($row) => [
                'name' => $row->name,
                'amount' => $row->amount,
                'currency' => $row->currency,
                'color' => $row->color,
            ])
            ->values();

        // Last 6 months income/expense by currency — one grouped query, bucketed by month.
        // SUBSTR(date, 1, 7) -> 'YYYY-MM' is portable across MySQL and SQLite.
        $trendRaw = $user->transactions()
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('transactions.transaction_date', '>=', now()->startOfMonth()->subMonths(5)->toDateString())
            ->whereIn('transactions.type', ['income', ...Transaction::SPENDING_TYPES])
            ->selectRaw('SUBSTR(transactions.transaction_date, 1, 7) as ym, transactions.type, accounts.currency, SUM(transactions.amount) as total')
            ->groupBy('ym', 'transactions.type', 'accounts.currency')
            ->get()
            ->groupBy('ym');

        $monthlyTrend = collect();
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->startOfMonth()->subMonths($i);
            $rows = $trendRaw->get($date->format('Y-m'), collect());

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

            $monthlyTrend->push([
                'month' => $date->format('M'),
                'income' => $income,
                'expense' => $expense,
                'scheduled' => [],
                'future' => false,
            ]);
        }

        // Recurring expenses still to come: the rest of this month plus the
        // next two months, which are appended as forecast-only buckets.
        $recurring = $user->recurringTransactions()
            ->with(['account:id,currency', 'category:id,name,color'])
            ->get();

        for ($i = 1; $i <= 2; $i++) {
            $monthlyTrend->push([
                'month' => now()->startOfMonth()->addMonths($i)->format('M'),
                'income' => [],
                'expense' => [],
                'scheduled' => [],
                'future' => true,
            ]);
        }

        $scheduled = [];
        $scheduleEnd = now()->startOfMonth()->addMonths(2)->endOfMonth();
        foreach ($recurring->where('is_active', true)->where('type', 'expense') as $r) {
            $currency = $r->account?->currency;
            if (! $currency) {
                continue;
            }
            foreach ($r->occurrencesBetween(now(), $scheduleEnd) as $due) {
                $key = $due->format('Y-m');
                $scheduled[$key][$currency] = round(($scheduled[$key][$currency] ?? 0) + $r->amount, 2);
            }
        }

        $currentIndex = 5;
        $monthlyTrend = $monthlyTrend->map(function ($bucket, $index) use ($scheduled, $currentIndex) {
            if ($index >= $currentIndex) {
                $key = now()->startOfMonth()->addMonths($index - $currentIndex)->format('Y-m');
                $bucket['scheduled'] = $scheduled[$key] ?? [];
            }

            return $bucket;
        });

        $subscriptions = $recurring
            ->where('type', 'expense')
            ->sortBy(fn ($r) => [! $r->is_active, $r->next_due_date->timestamp])
            ->values();

        $subscriptionsMonthly = $subscriptions
            ->where('is_active', true)
            ->filter(fn ($r) => $r->account?->currency !== null)
            ->groupBy(fn ($r) => $r->account->currency)
            ->map(fn ($items) => round($items->sum(fn ($r) => $r->monthlyEquivalent()), 2));

        $today = $user->localToday();
        $subscriptions = $subscriptions->take(5)->map(fn ($r) => [
            'id' => $r->id,
            'description' => $r->description,
            'amount' => $r->amount,
            'currency' => $r->account?->currency,
            'frequency' => $r->frequency,
            'next_due_date' => $r->next_due_date->toDateString(),
            'category' => $r->category ? ['name' => $r->category->name, 'color' => $r->category->color] : null,
            'status' => match (true) {
                ! $r->is_active => 'paused',
                $r->next_due_date->lt($today) => 'overdue',
                $r->next_due_date->lte($today->copy()->addDays(7)) => 'due_soon',
                default => 'active',
            },
        ]);

        $currentMonth = now()->month;
        $currentYear = now()->year;

        $budgets = $user->budgets()
            ->with('category')
            ->where('period_year', $currentYear)
            ->where(function ($q) use ($currentMonth) {
                $q->where('period_type', 'yearly')
                    ->orWhere(function ($q2) use ($currentMonth) {
                        $q2->where('period_type', 'monthly')
                            ->where('period_month', $currentMonth);
                    });
            })
            ->get()
            ->map(function ($budget) {
                // Compute spend once; derive percentage from it (avoids re-running the spend queries)
                $spent = $budget->getSpentAmount();
                $percentage = $budget->amount > 0 ? ($spent / $budget->amount) * 100 : 0;

                return [
                    'id' => $budget->id,
                    'category' => $budget->category->name,
                    'percentage' => $percentage,
                    'amount' => $budget->amount,
                    'spent' => $spent,
                    'status' => $percentage >= 100 ? 'exceeded' : ($percentage >= 80 ? 'warning' : 'ok'),
                    'currency' => $budget->currency,
                ];
            });

        $goals = $user->goals()
            ->where('is_active', true)
            ->where('is_completed', false)
            ->get()
            ->map(fn ($goal) => [
                'name' => $goal->name,
                'percentage' => $goal->getPercentageComplete(),
                'current_amount' => $goal->current_amount,
                'target_amount' => $goal->target_amount,
                'currency' => $goal->currency,
            ]);

        $upcomingReminders = $user->reminders()
            ->with('category')
            ->where('is_completed', false)
            ->where('due_date', '<', $user->localToday()->addDays(8)->toDateString())
            ->orderBy('due_date')
            ->take(5)
            ->get();

        return [
            'accounts' => $accounts,
            'balancesByCurrency' => $balancesByCurrency,
            'netWorth' => [
                'total' => round($netWorth['total'], 2),
                'baseCurrency' => $baseCurrency,
                'excludedCurrencies' => $netWorth['excluded'],
                // More than one currency in play, or one that couldn't be
                // converted, is when the converted figure adds information
                // beyond the per-currency breakdown already shown.
                'showConverted' => count($balancesByCurrency) > 1,
            ],
            'recentTransactions' => $recentTransactions,
            'onboarding' => $this->onboarding->for($user),
            'safeToSpend' => $this->safeToSpend->for($user),
            'incomeBasis' => $this->incomeBasis->for($user),
            'range' => $range,
            'incomeByCurrency' => $incomeByCurrency,
            'expensesByCurrency' => $expensesByCurrency,
            'previousIncomeByCurrency' => $previousIncomeByCurrency,
            'previousExpensesByCurrency' => $previousExpensesByCurrency,
            'categorySpending' => $categorySpending,
            'monthlyTrend' => $monthlyTrend,
            'budgets' => $budgets,
            'goals' => $goals,
            'upcomingReminders' => $upcomingReminders,
            'subscriptions' => $subscriptions,
            'subscriptionsMonthly' => $subscriptionsMonthly,
        ];
    }

    /**
     * Current period and the equal-length period before it, so the KPI
     * deltas compare like with like (e.g. Nov 1–23 vs Oct 1–23).
     *
     * @return array{Carbon, Carbon, Carbon, Carbon}
     */
    private function periodBounds(string $range): array
    {
        $to = now()->endOfDay();

        return match ($range) {
            'last-30' => [
                $from = now()->subDays(29)->startOfDay(),
                $to,
                $from->copy()->subDays(30),
                $from->copy()->subSecond(),
            ],
            '6-months' => [
                $from = now()->startOfMonth()->subMonths(5),
                $to,
                $from->copy()->subMonths(6),
                $from->copy()->subSecond(),
            ],
            default => [
                now()->startOfMonth(),
                $to,
                now()->subMonthNoOverflow()->startOfMonth(),
                now()->subMonthNoOverflow()->endOfDay(),
            ],
        };
    }
}
