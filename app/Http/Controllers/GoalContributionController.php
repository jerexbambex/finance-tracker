<?php

namespace App\Http\Controllers;

use App\Actions\Goals\AddGoalContribution;
use App\Actions\Goals\DeleteGoalContribution;
use App\Actions\Goals\UpdateGoalContribution;
use App\Actions\Goals\WithdrawFromGoal;
use App\Models\Goal;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

class GoalContributionController extends Controller
{
    use AuthorizesRequests;

    public function store(Request $request, Goal $goal, AddGoalContribution $contributor)
    {
        $this->authorize('update', $goal);

        $validated = $this->validateEntry($request);

        $contributor->handle($request->user(), $goal, $validated['amount'], $validated['contribution_date'], $validated['note'] ?? null);

        return redirect()->route('goals.index')->with('success', 'Contribution added successfully');
    }

    public function withdraw(Request $request, Goal $goal, WithdrawFromGoal $withdrawer)
    {
        $this->authorize('update', $goal);

        $validated = $this->validateEntry($request);

        $withdrawer->handle($request->user(), $goal, $validated['amount'], $validated['contribution_date'], $validated['note'] ?? null);

        return redirect()->route('goals.index')->with('success', 'Withdrawal recorded');
    }

    public function update(Request $request, Goal $goal, string $contribution, UpdateGoalContribution $updater)
    {
        $this->authorize('update', $goal);

        $validated = $this->validateEntry($request);

        $updater->handle($request->user(), $goal->contributions()->findOrFail($contribution), [
            'amount' => $validated['amount'],
            'date' => $validated['contribution_date'],
            'note' => $validated['note'] ?? null,
        ]);

        return redirect()->route('goals.index')->with('success', 'Entry updated');
    }

    public function destroy(Request $request, Goal $goal, string $contribution, DeleteGoalContribution $deleter)
    {
        $this->authorize('update', $goal);

        $deleter->handle($request->user(), $goal->contributions()->findOrFail($contribution));

        return redirect()->route('goals.index')->with('success', 'Entry deleted');
    }

    /**
     * @return array{amount: string, contribution_date: string, note?: string|null}
     */
    private function validateEntry(Request $request): array
    {
        return $request->validate([
            'amount' => 'required|numeric|min:0.01|max:999999999999',
            'note' => 'nullable|string|max:255',
            'contribution_date' => 'required|date',
        ]);
    }
}
