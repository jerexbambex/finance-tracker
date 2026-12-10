<?php

namespace App\Actions\Goals;

use App\Actions\Goals\Concerns\KeepsGoalBalance;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\User;
use App\Services\GoalMilestones;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes money out of a goal, recorded as a negative entry so the history
 * shows where the saved amount went. Can't take out more than the goal holds.
 */
class WithdrawFromGoal
{
    use KeepsGoalBalance;

    public function __construct(private GoalMilestones $milestones) {}

    /**
     * @throws ValidationException when the goal holds less than the amount
     */
    public function handle(User $user, Goal $goal, float|int|string $amount, mixed $date, ?string $note = null): GoalContribution
    {
        $cents = (int) round((float) $amount * 100);

        $withdrawal = DB::transaction(function () use ($user, $goal, $amount, $cents, $date, $note) {
            $this->lockGoal($goal);
            $this->ensureHistoryStaysPositive($goal, ['cents' => -$cents, 'date' => $date]);

            return GoalContribution::create([
                'goal_id' => $goal->id,
                'user_id' => $user->id,
                'amount' => -abs((float) $amount),
                'note' => $note,
                'contribution_date' => $date,
            ]);
        });

        $this->milestones->check($user, $goal);

        return $withdrawal;
    }
}
