<?php

namespace App\Actions\Goals;

use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\User;
use App\Services\GoalMilestones;
use Illuminate\Support\Facades\DB;

/**
 * Adds money to a goal. GoalContributionObserver recomputes its progress
 * and completion; then any milestone crossed is announced.
 */
class AddGoalContribution
{
    public function __construct(private GoalMilestones $milestones) {}

    public function handle(User $user, Goal $goal, float|int|string $amount, mixed $date, ?string $note = null): GoalContribution
    {
        $contribution = DB::transaction(fn () => GoalContribution::create([
            'goal_id' => $goal->id,
            'user_id' => $user->id,
            'amount' => $amount,
            'note' => $note,
            'contribution_date' => $date,
        ]));

        $this->milestones->check($user, $goal);

        return $contribution;
    }
}
