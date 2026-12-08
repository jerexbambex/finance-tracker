<?php

namespace App\Actions\Goals;

use App\Models\Goal;
use App\Models\User;
use App\Services\GoalMilestones;

/**
 * Edits a goal's details. Progress isn't editable (it follows contributions),
 * but a new target can complete or un-complete the goal and cross milestones.
 */
class UpdateGoal
{
    public function __construct(private GoalMilestones $milestones) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, Goal $goal, array $data): Goal
    {
        $wasCompleted = $goal->is_completed;
        $goal->update($data);

        $nowCompleted = $goal->fresh()->current_amount >= $goal->target_amount;
        if ($nowCompleted !== $wasCompleted) {
            $goal->update(['is_completed' => $nowCompleted]);
        }

        $this->milestones->check($user, $goal);

        return $goal;
    }
}
