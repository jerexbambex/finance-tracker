<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Account extends Model
{
    use HasFactory, HasUuids, LogsActivity;

    protected $fillable = [
        'user_id',
        'name',
        'type',
        'balance',
        'currency',
        'is_active',
        'description',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    // Convert cents to dollars for display
    public function getBalanceAttribute($value)
    {
        return $value / 100;
    }

    // Convert dollars to cents for storage (round to avoid float drift)
    public function setBalanceAttribute($value)
    {
        $this->attributes['balance'] = (int) round($value * 100);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * The account's opening balance transaction: the earliest, should there
     * be more than one.
     */
    public function openingTransaction(): ?Transaction
    {
        return $this->transactions()->where('type', 'opening')->orderBy('transaction_date')->orderBy('created_at')->first();
    }

    /**
     * The date of the account's earliest transaction other than its opening
     * balance, which must not come after it.
     */
    public function firstTransactionDate(): ?string
    {
        $date = $this->transactions()->where('type', '!=', 'opening')->min('transaction_date');

        return $date ? substr((string) $date, 0, 10) : null;
    }

    /**
     * The opening balance, signed, and the day it is the balance at the end of.
     *
     * @return array{amount: float, date: string}|null
     */
    public function openingBalance(): ?array
    {
        $opening = $this->openingTransaction();

        return $opening ? [
            'amount' => round(Transaction::signedBalanceDelta('opening', $opening->transfer_direction, (int) $opening->getRawOriginal('amount')) / 100, 2),
            'date' => $opening->transaction_date->toDateString(),
        ] : null;
    }

    /**
     * Money in and out over a date range, signed the way the balance is:
     * incoming transfer legs count as in, outgoing legs as out.
     *
     * @return array{in: float, out: float}
     */
    public function moneyInOut(string $from, string $to): array
    {
        $totals = $this->transactions()
            ->whereBetween('transaction_date', [$from, $to])
            ->selectRaw('
                SUM(CASE WHEN '.Transaction::SQL_MONEY_IN.' THEN amount ELSE 0 END) as money_in,
                SUM(CASE WHEN '.Transaction::SQL_MONEY_OUT.' THEN amount ELSE 0 END) as money_out
            ')
            ->first();

        return [
            'in' => ((int) ($totals->money_in ?? 0)) / 100,
            'out' => ((int) ($totals->money_out ?? 0)) / 100,
        ];
    }

    /**
     * The balance at the start of a day: every transaction dated before it.
     * Summed as two positive totals: amounts are unsigned, and MySQL
     * rejects negative results of unsigned arithmetic.
     */
    public function balanceBefore(string $date): float
    {
        $totals = $this->transactions()
            ->where('transaction_date', '<', $date.' 00:00:00')
            ->selectRaw('
                SUM(CASE WHEN '.Transaction::SQL_MONEY_IN.' THEN amount ELSE 0 END) as money_in,
                SUM(CASE WHEN '.Transaction::SQL_MONEY_OUT.' THEN amount ELSE 0 END) as money_out
            ')
            ->first();

        return round(((int) ($totals->money_in ?? 0) - (int) ($totals->money_out ?? 0)) / 100, 2);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'type', 'balance', 'currency', 'is_active'])
            ->logOnlyDirty();
    }
}
