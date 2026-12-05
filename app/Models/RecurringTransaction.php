<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class RecurringTransaction extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'account_id',
        'category_id',
        'type',
        'amount',
        'description',
        'frequency',
        'next_due_date',
        'is_active',
    ];

    protected $casts = [
        'amount' => 'integer',
        'next_due_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function getAmountAttribute($value)
    {
        return $value / 100;
    }

    public function setAmountAttribute($value)
    {
        $this->attributes['amount'] = (int) round($value * 100);
    }

    /**
     * Due dates of this schedule that fall within [$from, $to], walking
     * forward from next_due_date. Occurrences before $from (overdue or
     * simply in the past) are skipped, not reported.
     *
     * @return list<Carbon>
     */
    public function occurrencesBetween(Carbon $from, Carbon $to, int $max = 62): array
    {
        $cursor = $this->next_due_date->copy()->startOfDay();
        $from = $from->copy()->startOfDay();
        $dates = [];
        $steps = 0;

        while ($cursor->lt($from) && $steps++ < 1000) {
            $cursor = self::advance($cursor, $this->frequency);
        }

        while ($cursor->lte($to) && count($dates) < $max) {
            $dates[] = $cursor->copy();
            $cursor = self::advance($cursor, $this->frequency);
        }

        return $dates;
    }

    /**
     * What this schedule costs per month on average, e.g. a yearly 120.00
     * comes out at 10.00.
     */
    public function monthlyEquivalent(): float
    {
        return round($this->amount * match ($this->frequency) {
            'daily' => 365 / 12,
            'weekly' => 52 / 12,
            'biweekly' => 26 / 12,
            'quarterly' => 1 / 3,
            'yearly' => 1 / 12,
            default => 1,
        }, 2);
    }

    public static function advance(Carbon $date, string $frequency): Carbon
    {
        return match ($frequency) {
            'daily' => $date->copy()->addDay(),
            'weekly' => $date->copy()->addWeek(),
            'biweekly' => $date->copy()->addWeeks(2),
            'monthly' => $date->copy()->addMonth(),
            'quarterly' => $date->copy()->addMonths(3),
            'yearly' => $date->copy()->addYear(),
            default => $date->copy()->addMonth(),
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
