<?php

namespace App\Http\Controllers;

use App\Actions\Goals\CreateGoal;
use App\Actions\Goals\UpdateGoal;
use App\Currency;
use App\Models\Goal;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GoalController extends Controller
{
    use AuthorizesRequests;

    public function index()
    {
        $goals = auth()->user()->goals()
            ->where('is_active', true)
            ->with(['contributions' => fn ($query) => $query->latest('contribution_date')->latest()])
            ->get()
            ->map(function ($goal) {
                return [
                    'id' => $goal->id,
                    'name' => $goal->name,
                    'description' => $goal->description,
                    'target_amount' => $goal->target_amount,
                    'current_amount' => $goal->current_amount,
                    'currency' => $goal->currency,
                    'target_date' => $goal->target_date,
                    'category' => $goal->category,
                    'is_completed' => $goal->is_completed,
                    'percentage' => $goal->getPercentageComplete(),
                    'suggested_monthly' => $goal->suggestedMonthlyContribution(),
                    'contributions' => $goal->contributions->map(fn ($contribution) => [
                        'id' => $contribution->id,
                        'amount' => $contribution->amount,
                        'contribution_date' => $contribution->contribution_date?->toDateString(),
                        'note' => $contribution->note,
                    ])->values(),
                ];
            });

        return Inertia::render('goals/Index', [
            'goals' => $goals,
            'currencies' => $this->currencyOptions(),
        ]);
    }

    public function create()
    {
        return Inertia::render('goals/Create', [
            'currencies' => $this->currencyOptions(),
        ]);
    }

    private function currencyOptions()
    {
        return collect(Currency::cases())->map(fn ($c) => [
            'value' => $c->value,
            'label' => $c->label(),
        ]);
    }

    public function store(Request $request, CreateGoal $creator)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'target_amount' => 'required|numeric|min:0.01',
            'current_amount' => 'nullable|numeric|min:0',
            'currency' => 'required|string|size:3',
            'target_date' => 'nullable|date',
            'category' => 'nullable|string|max:100',
        ]);

        // A starting amount becomes the goal's first contribution.
        $startingAmount = (float) ($validated['current_amount'] ?? 0);
        unset($validated['current_amount']);

        $creator->handle($request->user(), $validated, $startingAmount);

        return redirect()->route('goals.index');
    }

    public function edit(Goal $goal)
    {
        $this->authorize('update', $goal);

        return Inertia::render('goals/Edit', [
            'goal' => $goal,
            'currencies' => $this->currencyOptions(),
        ]);
    }

    public function update(Request $request, Goal $goal, UpdateGoal $updater)
    {
        $this->authorize('update', $goal);

        // current_amount is NOT editable here — it is derived from contributions.
        // To change progress, add a contribution.
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'target_amount' => 'required|numeric|min:0.01',
            'currency' => 'required|string|size:3',
            'target_date' => 'nullable|date',
            'category' => 'nullable|string|max:100',
        ]);

        $updater->handle($request->user(), $goal, $validated);

        return redirect()->route('goals.index');
    }

    public function destroy(Goal $goal)
    {
        $this->authorize('delete', $goal);

        $goal->delete();

        return redirect()->route('goals.index');
    }
}
