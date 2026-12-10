<?php

namespace App\Actions\Goals\Concerns;

use App\Models\Goal;
use App\Models\GoalContribution;
use Illuminate\Validation\ValidationException;

/**
 * A goal's saved amount is the sum of its entries (deposits are positive,
 * withdrawals negative). No change may leave that sum below zero: a goal
 * can't hold less than nothing.
 */
trait KeepsGoalBalance
{
    /** Locks the goal so concurrent changes to its entries apply one at a time. */
    private function lockGoal(Goal $goal): void
    {
        Goal::whereKey($goal->id)->lockForUpdate()->first();
    }

    /**
     * @param  int  $changeCents  how the sum moves, in cents, if the change is made
     * @param  string|null  $except  an entry the change replaces or removes, left out of the current sum
     *
     * @throws ValidationException
     */
    private function ensureBalanceStaysPositive(Goal $goal, int $changeCents, ?string $except = null, string $field = 'amount'): void
    {
        $sum = (int) GoalContribution::where('goal_id', $goal->id)
            ->when($except, fn ($query) => $query->whereKeyNot($except))
            ->sum('amount');

        if ($sum + $changeCents < 0) {
            throw ValidationException::withMessages([
                $field => 'A goal can\'t go below zero, and this would leave it at '.number_format(($sum + $changeCents) / 100, 2).'.',
            ]);
        }
    }
}
