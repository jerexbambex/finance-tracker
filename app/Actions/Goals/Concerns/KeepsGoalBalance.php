<?php

namespace App\Actions\Goals\Concerns;

use App\Models\Goal;
use App\Models\GoalContribution;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * A goal's saved amount is the sum of its entries (deposits are positive,
 * withdrawals negative). No change may take it below zero at any point in
 * its history: a goal can't hold less than nothing, and money can't be
 * withdrawn before it was deposited.
 */
trait KeepsGoalBalance
{
    /** Locks the goal so concurrent changes to its entries apply one at a time. */
    private function lockGoal(Goal $goal): void
    {
        Goal::whereKey($goal->id)->lockForUpdate()->first();
    }

    /**
     * Replays the goal's entries in date order, as they'd be after the
     * change, and refuses it if the running total dips below zero.
     *
     * @param  array{cents: int, date: mixed, created_at?: mixed}|null  $entry  an entry the change adds or (with $except) puts in place of another
     * @param  string|null  $except  the entry the change replaces or removes
     *
     * @throws ValidationException
     */
    private function ensureHistoryStaysPositive(Goal $goal, ?array $entry, ?string $except = null, string $field = 'amount'): void
    {
        $entries = GoalContribution::where('goal_id', $goal->id)
            ->when($except, fn ($query) => $query->whereKeyNot($except))
            ->toBase()
            ->get(['id', 'amount', 'contribution_date', 'created_at'])
            ->map(fn ($row) => [
                'cents' => (int) $row->amount,
                'date' => CarbonImmutable::parse($row->contribution_date)->toDateString(),
                'created_at' => (string) $row->created_at,
                'id' => (string) $row->id,
            ]);

        if ($entry !== null) {
            $entries->push([
                'cents' => $entry['cents'],
                'date' => CarbonImmutable::parse($entry['date'])->toDateString(),
                'created_at' => (string) ($entry['created_at'] ?? now()),
                'id' => $except ?? "\u{10FFFF}",
            ]);
        }

        $running = 0;
        foreach ($entries->sortBy([['date', 'asc'], ['created_at', 'asc'], ['id', 'asc']]) as $row) {
            $running += $row['cents'];

            if ($running < 0) {
                throw ValidationException::withMessages([
                    $field => 'A goal can\'t go below zero, and this would leave it at '
                        .number_format($running / 100, 2).' on '.CarbonImmutable::parse($row['date'])->format('M j, Y').'.',
                ]);
            }
        }
    }
}
