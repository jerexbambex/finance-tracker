<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Transaction extends Model implements HasMedia
{
    use HasFactory, HasUuids, InteractsWithMedia, LogsActivity;

    protected $fillable = [
        'user_id',
        'account_id',
        'category_id',
        'type',
        'transfer_group_id',
        'transfer_direction',
        'refund_of_id',
        'amount',
        'currency',
        'description',
        'transaction_date',
        'notes',
        'is_recurring',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('receipts')
            ->singleFile();
    }

    protected $casts = [
        'transaction_date' => 'date',
        'is_recurring' => 'boolean',
    ];

    // Convert cents to dollars for display
    public function getAmountAttribute($value)
    {
        return $value / 100;
    }

    // Convert dollars to cents for storage (round to avoid float drift)
    public function setAmountAttribute($value)
    {
        $this->attributes['amount'] = (int) round($value * 100);
    }

    /**
     * Types that only set or correct an account's balance: they never count
     * as income or spending in reports and budgets.
     */
    public const BALANCE_TYPES = ['opening', 'adjustment'];

    /**
     * Types that make up spending: an expense counts, a refund (money back,
     * filed under the expense category it came from) takes it back. A refund
     * is never income.
     */
    public const SPENDING_TYPES = ['expense', 'refund'];

    /** The kind of category a transaction of this type is filed under: a refund goes back to spending. */
    public static function categoryTypeFor(string $type): string
    {
        return $type === 'income' ? 'income' : 'expense';
    }

    /**
     * Whether money in reads as a refund (money back on spending) rather than
     * income, from its description: "Refund", "Reversal", "Chargeback"...
     */
    public static function looksLikeRefund(string $description): bool
    {
        // Letter boundaries, not \b: "POS_REFUND" and "REFUND123" count, "Prefunded" doesn't.
        return (bool) preg_match('/(?<![a-z])(refund(s|ed)?|reversal|reversed|rvsl|charge[\s_-]?back)(?![a-z])/i', $description);
    }

    /**
     * SQL for a row's share of spending: its amount, negative for a refund.
     * Cast to signed: amounts are unsigned, and MySQL rejects negative
     * results of unsigned arithmetic. Sum it over SPENDING_TYPES rows.
     */
    public static function sqlSpent(string $table = 'transactions', string $amountColumn = 'amount'): string
    {
        $t = $table === '' ? '' : $table.'.';
        $typeTable = $table === 'transaction_splits' ? 'transactions.' : $t;

        return "(CASE WHEN {$typeTable}type = 'refund' THEN -CAST({$t}{$amountColumn} AS SIGNED) ELSE CAST({$t}{$amountColumn} AS SIGNED) END)";
    }

    /**
     * SQL conditions for a row that adds to / takes from its account's
     * balance, matching signedBalanceDelta. Amounts are stored unsigned, so
     * the sign comes from the type and transfer_direction.
     */
    public const SQL_MONEY_IN = "(type IN ('income', 'refund') OR (type IN ('opening', 'adjustment') AND (transfer_direction IS NULL OR transfer_direction <> 'out')) OR (type = 'transfer' AND transfer_direction = 'in'))";

    public const SQL_MONEY_OUT = "(type = 'expense' OR (type IN ('opening', 'adjustment') AND transfer_direction = 'out') OR (type = 'transfer' AND (transfer_direction IS NULL OR transfer_direction <> 'in')))";

    /**
     * Signed effect (in cents) a transaction of this shape has on its
     * account's balance: income and refunds add, expense subtracts. transfer_direction
     * gives the sign of the rest: a transfer leg adds when it is 'in'; an
     * opening balance or adjustment adds unless it is 'out' (an overdrawn
     * opening, a downward correction). This is the single source of truth
     * for that rule — TransactionObserver applies it live,
     * NetWorthReconstructor replays it over history, SQL_MONEY_IN/OUT sum it
     * in the database, and they must never disagree.
     */
    public static function signedBalanceDelta(?string $type, ?string $transferDirection, int $cents): int
    {
        return match ($type) {
            'income', 'refund' => $cents,
            'expense' => -$cents,
            'opening', 'adjustment' => $transferDirection === 'out' ? -$cents : $cents,
            'transfer' => $transferDirection === 'in' ? $cents : -$cents,
            default => 0,
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function splits()
    {
        return $this->hasMany(TransactionSplit::class);
    }

    /** The purchase a refund gives money back on, when the user linked one. */
    public function refundOf()
    {
        return $this->belongsTo(self::class, 'refund_of_id');
    }

    /** Refunds linked to this purchase (only refunds ever count, whatever else points here). */
    public function refunds()
    {
        return $this->hasMany(self::class, 'refund_of_id')->where('type', 'refund');
    }

    /** How much of this purchase has been refunded, in dollars. */
    public function refundedAmount(?string $exceptRefundId = null): float
    {
        $cents = $this->refunds()
            ->when($exceptRefundId, fn ($q) => $q->whereKeyNot($exceptRefundId))
            ->sum('amount');

        return (int) $cents / 100;
    }

    public function isSplit()
    {
        return $this->splits()->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['type', 'amount', 'currency', 'transaction_date', 'description'])
            ->logOnlyDirty();
    }

    /**
     * Split-aware spend per category, for a user over a date range: expenses
     * less refunds, never below zero. Non-split transactions count under their
     * own category; split parents are excluded and counted via their split
     * rows (so nothing double-counts). Count is the number of expenses.
     *
     * Returns a collection of objects:
     *   { category_id, name, color, currency, amount (dollars), count }
     * keyed by "{category_id}|{currency}".
     */
    public static function spendByCategory(string $userId, $start, $end): Collection
    {
        $direct = static::query()
            ->where('transactions.user_id', $userId)
            ->whereIn('transactions.type', self::SPENDING_TYPES)
            ->whereBetween('transactions.transaction_date', [$start, $end])
            ->whereDoesntHave('splits')
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->leftJoin('categories', 'transactions.category_id', '=', 'categories.id')
            ->selectRaw('transactions.category_id, categories.name as cat_name, categories.color as cat_color, accounts.currency, SUM('.self::sqlSpent().") as total, SUM(CASE WHEN transactions.type = 'expense' THEN 1 ELSE 0 END) as cnt")
            ->groupBy('transactions.category_id', 'categories.name', 'categories.color', 'accounts.currency')
            ->get();

        $split = TransactionSplit::query()
            ->join('transactions', 'transaction_splits.transaction_id', '=', 'transactions.id')
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->leftJoin('categories', 'transaction_splits.category_id', '=', 'categories.id')
            ->where('transactions.user_id', $userId)
            ->where('transactions.type', 'expense')
            ->whereBetween('transactions.transaction_date', [$start, $end])
            ->selectRaw('transaction_splits.category_id, categories.name as cat_name, categories.color as cat_color, accounts.currency, SUM(transaction_splits.amount) as total, COUNT(*) as cnt')
            ->groupBy('transaction_splits.category_id', 'categories.name', 'categories.color', 'accounts.currency')
            ->get();

        $merged = [];
        foreach ($direct->concat($split) as $row) {
            $key = ($row->category_id ?? 'none').'|'.$row->currency;
            if (! isset($merged[$key])) {
                $merged[$key] = (object) [
                    'category_id' => $row->category_id,
                    'name' => $row->cat_name ?? 'Uncategorized',
                    'color' => $row->cat_color ?? '#6b7280',
                    'currency' => $row->currency,
                    'amount' => 0.0,
                    'count' => 0,
                ];
            }
            $merged[$key]->amount += (int) $row->total / 100;
            $merged[$key]->count += (int) $row->cnt;
        }

        // A category refunded more than was spent in the range has no spend to show.
        return collect($merged)->filter(fn ($row) => $row->amount > 0)->values();
    }
}
