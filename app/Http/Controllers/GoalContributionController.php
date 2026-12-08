<?php

namespace App\Http\Controllers;

use App\Actions\Goals\AddGoalContribution;
use App\Models\Goal;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

class GoalContributionController extends Controller
{
    use AuthorizesRequests;

    public function store(Request $request, Goal $goal, AddGoalContribution $contributor)
    {
        $this->authorize('update', $goal);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'note' => 'nullable|string|max:255',
            'contribution_date' => 'required|date',
        ]);

        $contributor->handle($request->user(), $goal, $validated['amount'], $validated['contribution_date'], $validated['note'] ?? null);

        return redirect()->route('goals.index')->with('success', 'Contribution added successfully');
    }
}
