<?php

namespace App\Actions\Goals;

use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a savings goal. Progress is derived from contributions
 * (GoalContributionObserver), so a starting amount becomes the first one.
 */
class CreateGoal
{
    /**
     * @param  array{name: string, description?: ?string, target_amount: mixed, currency: string, target_date?: mixed, category?: ?string}  $data
     */
    public function handle(User $user, array $data, float $startingAmount = 0): Goal
    {
        return DB::transaction(function () use ($user, $data, $startingAmount) {
            $goal = $user->goals()->create($data);

            if ($startingAmount > 0) {
                GoalContribution::create([
                    'goal_id' => $goal->id,
                    'user_id' => $user->id,
                    'amount' => $startingAmount,
                    'note' => 'Starting amount',
                    'contribution_date' => now(),
                ]);
            }

            return $goal->refresh();
        });
    }
}
