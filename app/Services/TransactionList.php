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
     * @param  array{account_id?: ?string, category_id?: ?string, type?: ?string, neutral_kind?: ?string, currency?: ?string, date_from?: ?string, date_to?: ?string, search?: ?string, amount_min?: float|int|string|null, amount_max?: float|int|string|null, sort?: ?string}  $filters
     * @return HasMany<Transaction, User>|Builder<Transaction>
     */
    public function query(User $user, array $filters): HasMany|Builder
    {
        [$column, $direction] = match ($filters['sort'] ?? null) {
            'date_asc' => ['transaction_date', 'asc'],
            // The alias carries raw cents into the cursor: read through the
            // model, `amount` is in major units and wouldn't match the column.
            'amount_desc' => ['amount_cents', 'desc'],
            'amount_asc' => ['amount_cents', 'asc'],
            default => ['transaction_date', 'desc'],
        };

        // Filters come straight from the URL or a saved filter on the web:
        // ones that don't parse are ignored rather than failing the page.
        $dateFrom = $this->date($filters['date_from'] ?? null);
        $dateTo = $this->date($filters['date_to'] ?? null);
        $amountMin = $this->cents($filters['amount_min'] ?? null);
        $amountMax = $this->cents($filters['amount_max'] ?? null);

        $currency = isset($filters['currency']) && is_string($filters['currency']) && $filters['currency'] !== ''
            ? strtoupper($filters['currency'])
            : null;

        return $user->transactions()
            ->when($column === 'amount_cents', fn ($q) => $q->select('transactions.*', 'transactions.amount as amount_cents'))
            ->when($filters['account_id'] ?? null, fn ($q, $id) => $q->where('account_id', $id))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['neutral_kind'] ?? null, fn ($q, $kind) => $q->where('neutral_kind', $kind))
            // In the currency, or in one of the user's accounts in it: a
            // transaction keeps its currency if its account's is changed later.
            ->when($currency, fn ($q) => $q->where(fn ($sub) => $sub
                ->where('transactions.currency', $currency)
                ->orWhereIn('account_id', $user->accounts()->where('currency', $currency)->pluck('id'))))
            // Compare the column as is, so the index applies. The end is "before
            // the next day", which also holds where a date is stored with a time.
            ->when($dateFrom, fn ($q) => $q->where('transaction_date', '>=', $dateFrom->toDateString()))
            ->when($dateTo, fn ($q) => $q->where('transaction_date', '<', $dateTo->addDay()->toDateString()))
            ->when(is_string($filters['search'] ?? null) ? $filters['search'] : null, fn ($q, $search) => $q->searchDescription($search, $user->id))
            ->when($amountMin !== null, fn ($q) => $q->where('amount', '>=', $amountMin))
            ->when($amountMax !== null, fn ($q) => $q->where('amount', '<=', $amountMax))
            ->orderBy($column, $direction)
            ->orderBy('id', $direction);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /** A major-unit amount as cents, or null if it isn't a number. */
    private function cents(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value * 100) : null;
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
