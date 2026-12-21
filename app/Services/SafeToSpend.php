<?php

namespace App\Services;

use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "How much can I spend before month end without missing a bill or going
 * over my budget?" From the transactions the user records, never from
 * account balances (an opening balance or an adjustment typed in by hand
 * isn't income), so it can't be more than the month's income less its
 * spending. The smaller of two answers:
 *
 *   month:  this month's income − this month's spending
 *           − bills due by month end
 *   budget: this month's budgets added together
 *           − this month's spending − the same bills
 *           (only when there is a budget for the month)
 *
 * Both count the transactions on every account in the main currency.
 * Spending is expenses less refunds; transfers, opening balances and
 * adjustments are neither income nor spending.
 *
 * Bills are unpaid reminders and recurring expenses from those accounts,
 * including anything overdue; a due date already paid is not a bill (it's
 * in the spending once recorded). When a reminder and a recurring expense
 * look like the same bill (same amount, due within three days) it is
 * counted once.
 *
 * Deliberately conservative: income still to come is ignored. The budget
 * side is the month's budget less the month's spending, as the app's
 * Budget line shows it, so the two agree.
 */
class SafeToSpend
{
    private const SAME_BILL_WINDOW_DAYS = 3;

    /** Guards against runaway loops on bad data (e.g. a daily bill years overdue). */
    private const MAX_OCCURRENCES = 62;

    /**
     * Null when the user has no account in their main currency.
     *
     * @return array<string, mixed>|null
     */
    public function for(User $user, ?Carbon $today = null): ?array
    {
        $today = ($today ?? $user->localToday())->copy()->startOfDay();
        $periodEnd = $today->copy()->endOfMonth()->startOfDay();
        $currency = $user->base_currency ?: 'USD';

        $accountIds = $user->accounts()
            ->where('is_active', true)
            ->where('currency', $currency)
            ->pluck('id')
            ->all();

        if ($accountIds === []) {
            return null;
        }

        [$income, $spent] = $this->month($user, $currency, $today);
        $left = round($income - $spent, 2);

        $bills = [...$this->recurringBills($user, $accountIds, $periodEnd)];
        $bills = [...$bills, ...$this->reminderBills($user, $periodEnd, $bills)];

        usort($bills, fn ($a, $b) => [$a['due_date'], $a['name']] <=> [$b['due_date'], $b['name']]);
        $bills = array_map(fn ($bill) => $bill + ['overdue' => $bill['due_date'] < $today->toDateString()], $bills);

        $billsTotal = round(array_sum(array_column($bills, 'amount')), 2);
        $afterBills = round($left - $billsTotal, 2);
        $budget = $this->budget($user, $currency, $today, $spent, $billsTotal);
        $limitedBy = $budget !== null && $budget['left'] < $afterBills ? 'budget' : 'month';
        $available = $limitedBy === 'budget' ? $budget['left'] : $afterBills;
        $daysLeft = (int) $today->diffInDays($periodEnd) + 1;

        return [
            'currency' => $currency,
            'income' => $income,
            'spent' => $spent,
            'left' => $left,
            'bills_total' => $billsTotal,
            'budget' => $budget,
            'limited_by' => $limitedBy,
            'available' => $available,
            'per_day' => $available > 0 ? round($available / $daysLeft, 2) : 0.0,
            'days_left' => $daysLeft,
            'period_end' => $periodEnd->toDateString(),
            'bills' => $bills,
        ];
    }

    /**
     * This month's income and spending on the accounts in the main
     * currency, from the transactions recorded.
     *
     * @return array{0: float, 1: float} income, spent
     */
    private function month(User $user, string $currency, Carbon $today): array
    {
        $sum = fn (array $types) => (int) $user->transactions()
            ->whereIn('transactions.type', $types)
            ->whereBetween('transaction_date', [
                $today->copy()->startOfMonth()->toDateString(),
                $today->copy()->endOfMonth()->toDateString(),
            ])
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('accounts.currency', $currency)
            ->sum(DB::raw(Transaction::sqlSpent()));

        // Refunds can outweigh the month's spending: that's nothing spent, not less.
        return [round($sum(['income']) / 100, 2), round(max(0, $sum(Transaction::SPENDING_TYPES)) / 100, 2)];
    }

    /**
     * This month's budgets in the main currency, what has been spent this
     * month, and what is left once the bills are paid too. Null without a
     * budget for the month.
     *
     * @return array{total: float, spent: float, left: float}|null
     */
    private function budget(User $user, string $currency, Carbon $today, float $spent, float $billsTotal): ?array
    {
        $total = round((float) $user->budgets()
            ->where('period_type', 'monthly')
            ->where('period_year', $today->year)
            ->where('period_month', $today->month)
            ->where('currency', $currency)
            ->get(['amount'])
            ->sum('amount'), 2);

        if ($total <= 0) {
            return null;
        }

        return [
            'total' => $total,
            'spent' => $spent,
            'left' => round($total - $spent - $billsTotal, 2),
        ];
    }

    /**
     * Every unpaid occurrence of each active recurring expense up to the
     * period end. A due date paid already (by hand, or a payment linked to
     * it) isn't a bill any more, even before the overnight run moves the
     * schedule on.
     *
     * @param  list<string>  $accountIds
     * @return list<array{name: string, amount: float, due_date: string}>
     */
    private function recurringBills(User $user, array $accountIds, Carbon $periodEnd): array
    {
        $bills = [];

        $recurring = $user->recurringTransactions()
            ->where('is_active', true)
            ->where('type', 'expense')
            ->whereIn('account_id', $accountIds)
            ->whereDate('next_due_date', '<=', $periodEnd)
            ->with(['payments' => fn ($q) => $q->whereNotNull('bill_due_date')->select(['id', 'recurring_transaction_id', 'bill_due_date'])])
            ->get();

        foreach ($recurring as $item) {
            $paid = $item->payments->map(fn ($payment) => $payment->bill_due_date->toDateString())->all();
            $date = $item->next_due_date->copy()->startOfDay();
            for ($i = 0; $i < self::MAX_OCCURRENCES && $date->lte($periodEnd); $i++) {
                if (! in_array($date->toDateString(), $paid, true)) {
                    $bills[] = ['name' => $item->description, 'amount' => (float) $item->amount, 'due_date' => $date->toDateString()];
                }
                $date = RecurringTransaction::advance($date, $item->frequency, $item->anchorDay());
            }
        }

        return $bills;
    }

    /**
     * Unpaid reminders with an amount, skipping any that duplicate a recurring bill.
     *
     * @param  list<array{name: string, amount: float, due_date: string}>  $recurringBills
     * @return list<array{name: string, amount: float, due_date: string}>
     */
    private function reminderBills(User $user, Carbon $periodEnd, array $recurringBills): array
    {
        $bills = [];

        $reminders = $user->reminders()
            ->where('is_completed', false)
            ->whereNotNull('amount')
            ->whereDate('due_date', '<=', $periodEnd)
            ->get();

        foreach ($reminders as $reminder) {
            $amount = (float) $reminder->amount;
            $due = $reminder->due_date->copy()->startOfDay();

            $alreadyCounted = collect($recurringBills)->contains(
                fn ($bill) => abs($bill['amount'] - $amount) < 0.005
                    && abs(Carbon::parse($bill['due_date'])->diffInDays($due, false)) <= self::SAME_BILL_WINDOW_DAYS
            );

            if ($amount > 0 && ! $alreadyCounted) {
                $bills[] = ['name' => $reminder->title, 'amount' => $amount, 'due_date' => $due->toDateString()];
            }
        }

        return $bills;
    }
}
