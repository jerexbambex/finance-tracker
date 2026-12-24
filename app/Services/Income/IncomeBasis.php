<?php

namespace App\Services\Income;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The income a month's spending and saving are measured against, so ₦200k
 * saved reads as 10% of a ₦2m salary. Until the month ends it's the income
 * the user declared (the salary may not have landed yet); after that, what
 * they confirmed came in. Account balances and unconfirmed money never count.
 */
class IncomeBasis
{
    /**
     * @return array{month: string, currency: string, declared: ?float, confirmed: float, unconfirmed: array{count: int, total: float}, basis: array{amount: float, source: 'declared'|'confirmed'}}
     */
    public function for(User $user, ?Carbon $month = null): array
    {
        $thisMonth = $user->localToday()->startOfMonth();
        $month = ($month ?? $thisMonth)->copy()->startOfMonth();
        $currency = $user->declared_income_currency ?: ($user->base_currency ?: 'USD');
        $declared = $user->declared_income === null ? null : $user->declared_income / 100;

        $rows = $user->transactions()
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('accounts.currency', $currency)
            ->where('transactions.transaction_date', '>=', $month->toDateString())
            ->where('transactions.transaction_date', '<', $month->copy()->addMonth()->toDateString())
            ->where(fn ($q) => $q->where('transactions.type', 'income')
                ->orWhere(fn ($q) => $q->where('transactions.type', 'neutral')->where('transactions.neutral_kind', 'unconfirmed')))
            ->groupBy('transactions.type')
            ->selectRaw('transactions.type, COUNT(*) as n, SUM(transactions.amount) as total')
            ->toBase()
            ->get()
            ->keyBy('type');

        $confirmed = (int) ($rows->get('income')?->total ?? 0) / 100;
        $useDeclared = $declared !== null && $month->toDateString() >= $thisMonth->toDateString();

        return [
            'month' => $month->format('Y-m'),
            'currency' => $currency,
            'declared' => $declared,
            'confirmed' => $confirmed,
            'unconfirmed' => [
                'count' => (int) ($rows->get('neutral')?->n ?? 0),
                'total' => (int) ($rows->get('neutral')?->total ?? 0) / 100,
            ],
            'basis' => [
                'amount' => $useDeclared ? $declared : $confirmed,
                'source' => $useDeclared ? 'declared' : 'confirmed',
            ],
        ];
    }
}
