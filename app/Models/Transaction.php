<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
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
        'neutral_kind',
        'refund_of_id',
        'amount',
        'currency',
        'description',
        'transaction_date',
        'notes',
        'is_recurring',
        // The bill this pays, set by RecordBillPayment and the recurring job only.
        'reminder_id',
        'recurring_transaction_id',
        'bill_due_date',
    ];

    public function registerMediaCollections(): void
    {
        // Private: receipts are only reachable through signed, expiring URLs.
        $this->addMediaCollection('receipts')
            ->useDisk('receipts')
            ->singleFile();
    }

    protected $casts = [
        'transaction_date' => 'date',
        'is_recurring' => 'boolean',
        'bill_due_date' => 'date',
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

    /**
     * Why a `neutral` transaction is neither income nor spending. It moves
     * its account's balance (transfer_direction gives the sign), and that's
     * all: money lent, borrowed or paid back; money held for someone else;
     * the user's own money from another account. `unconfirmed` (below) is
     * money in the user hasn't said is income yet.
     */
    public const NEUTRAL_KINDS = ['loan', 'held', 'own_transfer'];

    public const UNCONFIRMED = 'unconfirmed';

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
    public const SQL_MONEY_IN = "(type IN ('income', 'refund') OR (type IN ('opening', 'adjustment', 'neutral') AND (transfer_direction IS NULL OR transfer_direction <> 'out')) OR (type = 'transfer' AND transfer_direction = 'in'))";

    public const SQL_MONEY_OUT = "(type = 'expense' OR (type IN ('opening', 'adjustment', 'neutral') AND transfer_direction = 'out') OR (type = 'transfer' AND (transfer_direction IS NULL OR transfer_direction <> 'in')))";

    /**
     * Signed effect (in cents) a transaction of this shape has on its
     * account's balance: income and refunds add, expense subtracts. transfer_direction
     * gives the sign of the rest: a transfer leg adds when it is 'in'; an
     * opening balance, adjustment or neutral row adds unless it is 'out' (an
     * overdrawn opening, a downward correction, money passed on). This is the single source of truth
     * for that rule — TransactionObserver applies it live,
     * NetWorthReconstructor replays it over history, SQL_MONEY_IN/OUT sum it
     * in the database, and they must never disagree.
     */
    public static function signedBalanceDelta(?string $type, ?string $transferDirection, int $cents): int
    {
        return match ($type) {
            'income', 'refund' => $cents,
            'expense' => -$cents,
            'opening', 'adjustment', 'neutral' => $transferDirection === 'out' ? -$cents : $cents,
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

    /** The reminder this pays, when it is a bill's payment. */
    public function reminder()
    {
        return $this->belongsTo(Reminder::class);
    }

    /** The schedule whose due date (bill_due_date) this pays. */
    public function recurringTransaction()
    {
        return $this->belongsTo(RecurringTransaction::class);
    }

    /** Whether this is a bill's payment: linked to one, or recorded by a schedule before links existed. */
    public function paysBill(): bool
    {
        return $this->reminder_id !== null || $this->recurring_transaction_id !== null || $this->is_recurring;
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

    /** InnoDB's default full-text stopwords: never indexed, so never required in a search. */
    private const SEARCH_STOPWORDS = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    /**
     * Up to this many transactions, a user's search reads their rows with
     * LIKE (milliseconds at this size); beyond it, the full-text index.
     */
    public const SEARCH_INDEX_FROM = 10_000;

    /**
     * Whether a user has SEARCH_INDEX_FROM transactions, kept in the process
     * for a few minutes so long-running workers notice a history that has
     * grown. It only picks how to search, never what matches, so a stale
     * answer costs speed at most.
     *
     * @var array<string, array{0: bool, 1: int}> long, expires at
     */
    private static array $longHistories = [];

    private const LONG_HISTORY_TTL_SECONDS = 600;

    private const LONG_HISTORY_MAX_CACHED = 1000;

    /**
     * Searches the user's transactions by description.
     *
     * Most histories are short: LIKE '%…%' over the user's rows takes
     * milliseconds and matches any part of the description.
     *
     * On a long history (SEARCH_INDEX_FROM or more) LIKE would read every row
     * (4.8 s for 1.2M), so on MySQL the full-text index on description is
     * used instead: every word must match a word or the start of one ("coff"
     * finds "Coffee", "trans" finds "E-Transfer", "offee" finds nothing).
     * Words the index leaves out (under 3 characters, stopwords like "to")
     * are matched with LIKE among the rows the others found; with only such
     * words it is LIKE.
     *
     * The full-text index spans every user's rows, so it is fast for words
     * that are rare across the whole table, slower for prefixes many users'
     * descriptions share. Hence short histories never use it.
     */
    public function scopeSearchDescription(Builder $query, ?string $term, string $userId): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        // Split where InnoDB's tokenizer does: "_" and combining marks stay inside a word.
        $words = preg_split('/[^\p{L}\p{N}\p{M}_]+/u', mb_strtolower($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $indexed = array_values(array_filter($words, fn (string $word) => mb_strlen($word) >= 3 && ! in_array($word, self::SEARCH_STOPWORDS, true)));
        $fullText = in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        if (! $fullText || $indexed === [] || ! self::hasLongHistory($userId)) {
            Like::contains($query, 'transactions.description', $term);

            return;
        }

        $query->whereFullText('transactions.description', implode(' ', array_map(fn (string $word) => '+'.$word.'*', $indexed)), ['mode' => 'boolean']);

        foreach (array_diff($words, $indexed) as $word) {
            Like::contains($query, 'transactions.description', $word);
        }
    }

    /** Whether the user has SEARCH_INDEX_FROM transactions: reads at most that many index entries. */
    public static function hasLongHistory(string $userId): bool
    {
        [$long, $expiresAt] = self::$longHistories[$userId] ?? [false, 0];
        if ($expiresAt > time()) {
            return $long;
        }

        if (count(self::$longHistories) >= self::LONG_HISTORY_MAX_CACHED) {
            self::$longHistories = [];
        }

        $long = static::query()
            ->where('user_id', $userId)
            ->offset(self::SEARCH_INDEX_FROM - 1)
            ->limit(1)
            ->toBase()
            ->value('id') !== null;

        self::$longHistories[$userId] = [$long, time() + self::LONG_HISTORY_TTL_SECONDS];

        return $long;
    }
}
