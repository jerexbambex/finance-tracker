<?php

namespace App\Models;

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
        'is_recurring',
        'frequency',
        'is_completed',
        'completed_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'is_recurring' => 'boolean',
        'is_completed' => 'boolean',
        'completed_at' => 'datetime',
    ];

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

    // Due dates are whole days: compare against today's date, not "now".
    // (isPast() is true all of the due day, and Carbon 3's diffInDays() is
    // signed, which made every future reminder count as "soon".)
    public function isOverdue()
    {
        return ! $this->is_completed && $this->due_date->copy()->startOfDay()->lt(today());
    }

    public function isDueToday()
    {
        return ! $this->is_completed && $this->due_date->isSameDay(today());
    }

    public function isDueSoon()
    {
        if ($this->is_completed) {
            return false;
        }

        $due = $this->due_date->copy()->startOfDay();

        return $due->gt(today()) && $due->lte(today()->addDays(7));
    }
}
