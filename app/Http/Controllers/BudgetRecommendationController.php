<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesOwnership;
use App\Services\BudgetRecommendations;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BudgetRecommendationController extends Controller
{
    use ScopesOwnership;

    public function index(BudgetRecommendations $recommendations)
    {
        return Inertia::render('budgets/Recommendations', [
            'recommendations' => $recommendations->for(auth()->user()),
        ]);
    }

    public function apply(Request $request, BudgetRecommendations $recommendations)
    {
        $validated = $request->validate([
            'category_id' => ['required', $this->ownedCategoryExists()],
            'amount' => 'required|numeric|min:0.01',
            'currency' => 'required|string|size:3',
        ]);

        $budget = $recommendations->apply($request->user(), $validated['category_id'], (float) $validated['amount'], strtoupper($validated['currency']));

        if (! $budget->wasRecentlyCreated) {
            return redirect()->back()->with('error', 'That category already has a budget this month.');
        }

        return redirect()->back()->with('success', 'Budget created from recommendation');
    }
}
