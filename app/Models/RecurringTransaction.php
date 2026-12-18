<?php

namespace App\Models;

use App\Support\Recurrence;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'anchor_day' => 'integer',
        'is_active' => 'boolean',
    ];

    /** Set while advanceSchedule() moves the date, so the anchor is kept. */
    protected bool $advancingSchedule = false;

    protected static function booted(): void
    {
        // A due date set by the owner (create, edit, admin) re-anchors the
        // schedule on that day; one advanced by the schedule itself does not.
        static::saving(function (self $recurring) {
            if ($recurring->isDirty('next_due_date') && ! $recurring->advancingSchedule) {
                $recurring->anchor_day = $recurring->next_due_date?->day;
            }
        });

        static::saved(fn (self $recurring) => $recurring->advancingSchedule = false);
    }

    /** Move next_due_date one period on, keeping the anchor day. Does not save. */
    public function advanceSchedule(): void
    {
        $this->anchor_day ??= $this->next_due_date->day;
        $this->next_due_date = self::advance($this->next_due_date, $this->frequency, $this->anchor_day);
        $this->advancingSchedule = true;
    }

    /** The day of month this schedule is meant to fall on. */
    public function anchorDay(): int
    {
        return $this->anchor_day ?? $this->next_due_date->day;
    }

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
            $cursor = self::advance($cursor, $this->frequency, $this->anchorDay());
        }

        while ($cursor->lte($to) && count($dates) < $max) {
            $dates[] = $cursor->copy();
            $cursor = self::advance($cursor, $this->frequency, $this->anchorDay());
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

    public static function advance(CarbonInterface $date, ?string $frequency, ?int $anchorDay = null): CarbonInterface
    {
        return Recurrence::next($date, $frequency, $anchorDay);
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

    /** Transactions recorded as this schedule's payments, one per due date. */
    public function payments(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * How many days before its due date a payment still counts as this due
     * date's, not the one before: a week, but less than half a period, so a
     * weekly schedule's early payment is never taken for last week's.
     */
    public function earlyDays(): int
    {
        return match ($this->frequency) {
            'daily' => 0,
            'weekly' => 3,
            default => 7,
        };
    }
}
