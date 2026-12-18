<?php

namespace App\Models;

use App\Support\Recurrence;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Reminder extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'category_id',
        'title',
        'description',
        'amount',
        'due_date',
        'anchor_day',
        'is_recurring',
        'frequency',
        'is_completed',
        'completed_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'anchor_day' => 'integer',
        'is_recurring' => 'boolean',
        'is_completed' => 'boolean',
        'completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A due date set by the owner anchors the reminder on that day. The
        // next occurrence of a recurring reminder is created with the anchor
        // passed along, so a reminder on the 31st returns to it after February.
        static::saving(function (self $reminder) {
            if ($reminder->isDirty('due_date') && ! $reminder->isDirty('anchor_day')) {
                $reminder->anchor_day = $reminder->due_date?->day;
            }
        });
    }

    /** Due date of the next occurrence of a recurring reminder. */
    public function nextDueDate(): CarbonInterface
    {
        return Recurrence::next(
            $this->due_date,
            $this->frequency === 'monthly' ? 'monthly' : 'yearly',
            $this->anchor_day ?? $this->due_date->day,
        );
    }

    public function getAmountAttribute($value)
    {
        return $value ? $value / 100 : null;
    }

    public function setAmountAttribute($value)
    {
        $this->attributes['amount'] = $value ? (int) round($value * 100) : null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /** The transaction recorded as this bill's payment, if any. */
    public function payment()
    {
        return $this->hasOne(Transaction::class);
    }

    // Due dates are whole days: compare against today's date, not "now".
    // (isPast() is true all of the due day, and Carbon 3's diffInDays() is
    // signed, which made every future reminder count as "soon".)
    // "Today" is the owner's calendar day (see User::localToday()); pass it in
    // when checking many reminders of one user.
    public function isOverdue(?CarbonInterface $today = null)
    {
        return ! $this->is_completed && $this->due_date->copy()->startOfDay()->lt($this->today($today));
    }

    public function isDueToday(?CarbonInterface $today = null)
    {
        return ! $this->is_completed && $this->due_date->isSameDay($this->today($today));
    }

    public function isDueSoon(?CarbonInterface $today = null)
    {
        if ($this->is_completed) {
            return false;
        }

        $today = $this->today($today);
        $due = $this->due_date->copy()->startOfDay();

        return $due->gt($today) && $due->lte($today->copy()->addDays(7));
    }

    private function today(?CarbonInterface $today): CarbonInterface
    {
        return $today ?? $this->user?->localToday() ?? today();
    }
}
