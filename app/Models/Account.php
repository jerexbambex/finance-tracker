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
     * Money in and out over a date range, signed the way the balance is:
     * incoming transfer legs count as in, outgoing legs as out.
     *
     * @return array{in: float, out: float}
     */
    public function moneyInOut(string $from, string $to): array
    {
        $totals = $this->transactions()
            ->whereBetween('transaction_date', [$from, $to])
            ->selectRaw("
                SUM(CASE WHEN type IN ('income', 'opening') OR (type = 'transfer' AND transfer_direction = 'in') THEN amount ELSE 0 END) as money_in,
                SUM(CASE WHEN type = 'expense' OR (type = 'transfer' AND (transfer_direction IS NULL OR transfer_direction <> 'in')) THEN amount ELSE 0 END) as money_out
            ")
            ->first();

        return [
            'in' => ((int) ($totals->money_in ?? 0)) / 100,
            'out' => ((int) ($totals->money_out ?? 0)) / 100,
        ];
    }

    /**
     * The balance at the start of a day: every transaction dated before it.
     */
    public function balanceBefore(string $date): float
    {
        $row = $this->transactions()
            ->where('transaction_date', '<', $date.' 00:00:00')
            ->selectRaw("
                SUM(CASE WHEN type IN ('income', 'opening') OR (type = 'transfer' AND transfer_direction = 'in') THEN amount
                         WHEN type = 'expense' OR type = 'transfer' THEN -amount
                         ELSE 0 END) as balance
            ")
            ->first();

        return round(((int) ($row->balance ?? 0)) / 100, 2);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'type', 'balance', 'currency', 'is_active'])
            ->logOnlyDirty();
    }
}
