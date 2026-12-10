<?php

namespace App\Actions\Goals;

use App\Actions\Goals\Concerns\KeepsGoalBalance;
use App\Models\GoalContribution;
use App\Models\User;
use App\Services\GoalMilestones;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Removes a goal entry, e.g. one recorded by mistake. A deposit that later
 * withdrawals depend on can't be removed: the goal would drop below zero.
 */
class DeleteGoalContribution
{
    use KeepsGoalBalance;

    public function __construct(private GoalMilestones $milestones) {}

    /**
     * @throws ValidationException when removing it would take the goal below zero
     */
    public function handle(User $user, GoalContribution $contribution): void
    {
        $goal = $contribution->goal;

        DB::transaction(function () use ($goal, $contribution) {
            $this->lockGoal($goal);
            $this->ensureHistoryStaysPositive($goal, null, except: $contribution->id, field: 'contribution');

            $contribution->delete();
        });

        $this->milestones->check($user, $goal);
    }
}
