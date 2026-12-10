<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * The transactions list, filtered and sorted: one query for the web page
 * and GET /api/v1/transactions.
 *
 * Shaped so MySQL can answer from the (user_id, transaction_date) index on
 * any history size (measured on 1.2M rows for one user):
 *
 * - Ties are broken on `id`, not `created_at`. InnoDB secondary indexes end
 *   with the primary key, so (user_id, transaction_date, id) is already in
 *   index order; `created_at` forced a sort of every matching row (5 s -> 1 ms).
 * - Dates compare the raw column. whereDate() wraps it in DATE(), which no
 *   index can serve (1.5 s -> 2 ms for a month).
 * - Refund totals come from one grouped query for the rows shown
 *   (refundTotals), not a subquery per row that MySQL ran as a full table
 *   scan (9-11 s, whatever the history size).
 *
 * Paginate with cursorPaginate(): the next page continues after the last row
 * shown, at the same cost however far back it is, with no count of every row.
 */
class TransactionList
{
    /** Range presets for the list, keyed as the web page's `range` param. */
    public const RANGES = ['28d', 'month', '3m', 'all'];

    public const DEFAULT_RANGE = '28d';

    /**
     * @param  array{account_id?: ?string, category_id?: ?string, type?: ?string, currency?: ?string, date_from?: ?string, date_to?: ?string, search?: ?string, amount_min?: float|int|string|null, amount_max?: float|int|string|null, sort?: ?string}  $filters
     * @return HasMany<Transaction, User>|Builder<Transaction>
     */
    public function query(User $user, array $filters): HasMany|Builder
    {
        [$column, $direction] = match ($filters['sort'] ?? null) {
            'date_asc' => ['transaction_date', 'asc'],
            'amount_desc' => ['amount', 'desc'],
            'amount_asc' => ['amount', 'asc'],
            default => ['transaction_date', 'desc'],
        };

        return $user->transactions()
            ->when($filters['account_id'] ?? null, fn ($q, $id) => $q->where('account_id', $id))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['currency'] ?? null, fn ($q, $currency) => $q->where('transactions.currency', strtoupper($currency)))
            // Compare the column as is, so the index applies. The end is "before
            // the next day", which also holds where a date is stored with a time.
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->where('transaction_date', '>=', CarbonImmutable::parse($date)->toDateString()))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->where('transaction_date', '<', CarbonImmutable::parse($date)->addDay()->toDateString()))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('description', 'like', '%'.$search.'%'))
            // Amounts are stored in cents.
            ->when(isset($filters['amount_min']) && $filters['amount_min'] !== '', fn ($q) => $q->where('amount', '>=', (int) round($filters['amount_min'] * 100)))
            ->when(isset($filters['amount_max']) && $filters['amount_max'] !== '', fn ($q) => $q->where('amount', '<=', (int) round($filters['amount_max'] * 100)))
            ->orderBy($column, $direction)
            ->orderBy('id', $direction);
    }

    /**
     * Sets `refunded_cents` (the sum of refunds linked to it) on each
     * transaction, with one query for the whole set.
     *
     * @param  Collection<int, Transaction>  $transactions
     */
    public function withRefundTotals(Collection $transactions): void
    {
        $ids = $transactions->where('type', 'expense')->pluck('id');

        $totals = $ids->isEmpty() ? collect() : Transaction::query()
            ->whereIn('refund_of_id', $ids)
            ->where('type', 'refund')
            ->groupBy('refund_of_id')
            ->selectRaw('refund_of_id, sum(amount) as total')
            ->toBase()
            ->pluck('total', 'refund_of_id');

        $transactions->each(fn (Transaction $transaction) => $transaction->setAttribute(
            'refunded_cents',
            $transaction->type === 'expense' ? (int) ($totals[$transaction->id] ?? 0) : null,
        ));
    }

    /**
     * The first day a range preset covers, in the user's timezone, or null
     * for all time. Presets have no end date, so future-dated entries show.
     */
    public function rangeStart(string $range, ?string $timezone): ?string
    {
        $today = CarbonImmutable::now($timezone ?: config('app.timezone'))->startOfDay();

        return match ($range) {
            // Today and the 27 days before it.
            '28d' => $today->subDays(27)->toDateString(),
            'month' => $today->startOfMonth()->toDateString(),
            '3m' => $today->subMonthsNoOverflow(3)->addDay()->toDateString(),
            default => null,
        };
    }
}
