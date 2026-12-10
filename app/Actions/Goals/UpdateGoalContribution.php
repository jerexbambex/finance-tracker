<?php

namespace App\Actions\Goals;

use App\Actions\Goals\Concerns\KeepsGoalBalance;
use App\Models\GoalContribution;
use App\Models\User;
use App\Services\GoalMilestones;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrects a goal entry's amount, date or note. The amount is given unsigned:
 * a deposit stays a deposit and a withdrawal stays a withdrawal.
 */
class UpdateGoalContribution
{
    use KeepsGoalBalance;

    public function __construct(private GoalMilestones $milestones) {}

    /**
     * @param  array{amount: float|int|string, date: mixed, note?: string|null}  $data
     *
     * @throws ValidationException when the change would take the goal below zero
     */
    public function handle(User $user, GoalContribution $contribution, array $data): GoalContribution
    {
        $goal = $contribution->goal;
        $sign = $contribution->amount < 0 ? -1 : 1;
        $amount = $sign * abs((float) $data['amount']);

        DB::transaction(function () use ($goal, $contribution, $amount, $data) {
            $this->lockGoal($goal);
            $this->ensureHistoryStaysPositive($goal, [
                'cents' => (int) round($amount * 100),
                'date' => $data['date'],
                'created_at' => $contribution->created_at,
            ], except: $contribution->id);

            $contribution->update([
                'amount' => $amount,
                'contribution_date' => $data['date'],
                'note' => $data['note'] ?? null,
            ]);
        });

        $this->milestones->check($user, $goal);

        return $contribution;
    }
}
