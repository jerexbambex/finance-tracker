<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "How much of my budget can I still spend this month without missing a
 * bill?" The budget is the plan for the month, and bills are part of it:
 *
 *   left:      this month's budgets added together − everything spent
 *              this month
 *   available: left − what's held back for the bills still to pay
 *
 * Nothing else goes in: not income, not account balances. Without a budget
 * for the month there's nothing to work it out from, so `available` is
 * null, but the bills are still listed.
 *
 * Spending is expenses less refunds on every account in the main currency;
 * transfers, opening balances and adjustments aren't spending. It's the
 * same figure as the Budgets page's spent, so the two agree.
 *
 * Bills are unpaid reminders and recurring expenses from those accounts due
 * by month end, overdue ones too; a due date already paid is not a bill
 * (it's in the spending once recorded). When a reminder and a recurring
 * expense look like the same bill (same amount, due within three days) it
 * is counted once. What's held back for them comes out of their categories'
 * budgets: see withSetAside.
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

        $budgets = $user->budgets()
            ->where('period_type', 'monthly')
            ->where('period_year', $today->year)
            ->where('period_month', $today->month)
            ->where('currency', $currency)
            ->get();
        $total = round((float) $budgets->sum('amount'), 2);
        $budget = $total > 0 ? $total : null;
        $spent = $this->spent($user, $currency, $today);

        $bills = [...$this->recurringBills($user, $accountIds, $periodEnd)];
        $bills = [...$bills, ...$this->reminderBills($user, $periodEnd, $bills)];

        usort($bills, fn ($a, $b) => [$a['due_date'], $a['name']] <=> [$b['due_date'], $b['name']]);
        $bills = array_map(fn ($bill) => $bill + ['overdue' => $bill['due_date'] < $today->toDateString()], $bills);
        $bills = $budget === null
            ? array_map(fn ($bill) => $bill + ['set_aside' => 0.0], $bills)
            : $this->withSetAside($bills, $budgets);

        $setAside = round(array_sum(array_column($bills, 'set_aside')), 2);
        $left = $budget === null ? null : round($budget - $spent, 2);
        $available = $left === null ? null : round($left - $setAside, 2);
        $daysLeft = (int) $today->diffInDays($periodEnd) + 1;

        return [
            'currency' => $currency,
            'budget' => $budget,
            'spent' => $spent,
            'left' => $left,
            'bills_total' => round(array_sum(array_column($bills, 'amount')), 2),
            'set_aside' => $setAside,
            'available' => $available,
            'per_day' => $available === null ? null : ($available > 0 ? round($available / $daysLeft, 2) : 0.0),
            'days_left' => $daysLeft,
            'period_end' => $periodEnd->toDateString(),
            'bills' => array_map(fn ($bill) => [
                'name' => $bill['name'],
                'amount' => $bill['amount'],
                'set_aside' => $bill['set_aside'],
                'due_date' => $bill['due_date'],
                'overdue' => $bill['overdue'],
            ], $bills),
        ];
    }

    /**
     * Everything spent this month on the accounts in the main currency:
     * expenses less refunds, from the transactions recorded.
     */
    private function spent(User $user, string $currency, Carbon $today): float
    {
        $cents = (int) $user->transactions()
            ->whereIn('transactions.type', Transaction::SPENDING_TYPES)
            ->whereBetween('transaction_date', [
                $today->copy()->startOfMonth()->toDateString(),
                $today->copy()->endOfMonth()->toDateString(),
            ])
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('accounts.currency', $currency)
            ->sum(DB::raw(Transaction::sqlSpent()));

        // Refunds can outweigh the month's spending: that's nothing spent, not less.
        return round(max(0, $cents) / 100, 2);
    }

    /**
     * What each bill holds back from the budget (`set_aside`). Bills are
     * part of the budget, so a bill in a category with a budget is held
     * from what that category has left, and the category's bills together
     * hold no more than that, the earliest due first. Past that, the bill is
     * either recorded in the category already (paid by hand without marking
     * it paid) or will take the category over its budget, which the Budgets
     * page shows. A bill with no category, or in one without a budget this
     * month, is held in full: paying it adds to the month's spending all the
     * same.
     *
     * @param  list<array{name: string, amount: float, due_date: string, category_id: ?string, overdue: bool}>  $bills
     * @param  Collection<int, Budget>  $budgets
     * @return list<array{name: string, amount: float, due_date: string, category_id: ?string, overdue: bool, set_aside: float}>
     */
    private function withSetAside(array $bills, Collection $budgets): array
    {
        $room = $budgets->whereNotNull('category_id')
            ->groupBy('category_id')
            ->map(fn (Collection $same) => max(0, round($same->sum('amount') - $same->first()->getSpentAmount(), 2)))
            ->all();

        return array_map(function ($bill) use (&$room) {
            $category = $bill['category_id'];
            if ($category === null || ! array_key_exists($category, $room)) {
                return $bill + ['set_aside' => $bill['amount']];
            }
            $held = min($bill['amount'], $room[$category]);
            $room[$category] = round($room[$category] - $held, 2);

            return $bill + ['set_aside' => round($held, 2)];
        }, $bills);
    }

    /**
     * Every unpaid occurrence of each active recurring expense up to the
     * period end. A due date paid already (by hand, or a payment linked to
     * it) isn't a bill any more, even before the overnight run moves the
     * schedule on.
     *
     * @param  list<string>  $accountIds
     * @return list<array{name: string, amount: float, due_date: string, category_id: ?string}>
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
                    $bills[] = ['name' => $item->description, 'amount' => (float) $item->amount, 'due_date' => $date->toDateString(), 'category_id' => $item->category_id];
                }
                $date = RecurringTransaction::advance($date, $item->frequency, $item->anchorDay());
            }
        }

        return $bills;
    }

    /**
     * Unpaid reminders with an amount, skipping any that duplicate a recurring bill.
     *
     * @param  list<array{name: string, amount: float, due_date: string, category_id: ?string}>  $recurringBills
     * @return list<array{name: string, amount: float, due_date: string, category_id: ?string}>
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
                $bills[] = ['name' => $reminder->title, 'amount' => $amount, 'due_date' => $due->toDateString(), 'category_id' => $reminder->category_id];
            }
        }

        return $bills;
    }
}
