<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's answers to the Margin app's first-run questions. Amounts are
 * stored in cents and read in major units, like the other money columns
 * (see AMOUNT_HANDLING.md); both may be null.
 */
class OnboardingAnswers extends Model
{
    use HasUuids;

    public const STATUSES = ['completed', 'skipped'];

    protected $table = 'onboarding_answers';

    protected $fillable = [
        'user_id',
        'status',
        'currency',
        'monthly_income',
        'top_expense',
        'goal',
        'goal_amount',
        'notifications',
        'answered_at',
    ];

    protected $casts = [
        'notifications' => 'boolean',
        'answered_at' => 'datetime',
    ];

    public function getMonthlyIncomeAttribute($value): ?float
    {
        return $value === null ? null : $value / 100;
    }

    public function setMonthlyIncomeAttribute($value): void
    {
        $this->attributes['monthly_income'] = $value === null ? null : (int) round($value * 100);
    }

    public function getGoalAmountAttribute($value): ?float
    {
        return $value === null ? null : $value / 100;
    }

    public function setGoalAmountAttribute($value): void
    {
        $this->attributes['goal_amount'] = $value === null ? null : (int) round($value * 100);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
