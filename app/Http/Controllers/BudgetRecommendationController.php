<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesOwnership;
use App\Models\Category;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BudgetRecommendationController extends Controller
{
    use ScopesOwnership;

    public function index()
    {
        $user = auth()->user();

        // The last three complete months. The current month is left out: it
        // is partial, and counting it dragged every average down.
        $thisMonth = now()->startOfMonth();
        $months = collect([3, 2, 1])->map(fn ($i) => $thisMonth->copy()->subMonths($i));

        // One query: spending per category, currency and month
        $spendingRows = $user->transactions()
            ->where('type', 'expense')
            ->where('transaction_date', '>=', $months->first()->toDateString())
            ->where('transaction_date', '<', $thisMonth->toDateString())
            // SUBSTR(date, 1, 7) -> 'YYYY-MM' is portable across MySQL and SQLite.
            ->selectRaw('category_id, currency, SUBSTR(transaction_date, 1, 7) as ym, SUM(amount) as total')
            ->groupBy('category_id', 'currency', 'ym')
            ->get()
            ->groupBy('category_id');

        // One query: already-budgeted category IDs this month
        $budgetedIds = $user->budgets()
            ->where('period_type', 'monthly')
            ->where('period_year', now()->year)
            ->where('period_month', now()->month)
            ->pluck('category_id')
            ->flip();

        $recommendations = Category::where(function ($q) use ($user) {
            $q->whereNull('user_id')->orWhere('user_id', $user->id);
        })
            ->where('is_active', true)
            ->where('type', 'expense')
            ->get()
            ->map(function ($category) use ($spendingRows, $budgetedIds, $months) {
                if ($budgetedIds->has($category->id)) {
                    return null;
                }

                $categoryRows = $spendingRows->get($category->id, collect());
                if ($categoryRows->isEmpty()) {
                    return null;
                }

                // Budgets are single-currency: use the currency this category
                // is mostly spent in, and only its amounts.
                $currency = $categoryRows->groupBy('currency')
                    ->map(fn ($rows) => $rows->sum('total'))
                    ->sortDesc()
                    ->keys()
                    ->first() ?? 'USD';

                $monthly = $months->map(fn ($month) => [
                    'month' => $month->format('M'),
                    'amount' => $categoryRows
                        ->where('currency', $currency)
                        ->filter(fn ($r) => $r->ym === $month->format('Y-m'))
                        ->sum('total') / 100,
                ])->values();

                $avgSpending = round($monthly->avg('amount'), 2);
                if ($avgSpending <= 0) {
                    return null;
                }

                return [
                    'category_id' => $category->id,
                    'category_name' => $category->name,
                    'category_color' => $category->color,
                    'avg_spending' => $avgSpending,
                    'recommended_amount' => round($avgSpending * 1.1, 2),
                    'currency' => $currency,
                    'monthly' => $monthly,
                    'has_budget' => false,
                ];
            })
            ->filter()
            ->sortByDesc('avg_spending')
            ->values();

        return Inertia::render('budgets/Recommendations', [
            'recommendations' => $recommendations,
        ]);
    }

    public function apply(Request $request)
    {
        $validated = $request->validate([
            'category_id' => ['required', $this->ownedCategoryExists()],
            'amount' => 'required|numeric|min:0.01',
            'currency' => 'required|string|size:3',
        ]);

        // A category has one monthly budget per month (unique index), so a
        // repeat click returns the existing one instead of a database error.
        $budget = auth()->user()->budgets()->firstOrCreate([
            'category_id' => $validated['category_id'],
            'period_type' => 'monthly',
            'period_year' => now()->year,
            'period_month' => now()->month,
        ], [
            'amount' => $validated['amount'],
            'currency' => $validated['currency'],
        ]);

        if (! $budget->wasRecentlyCreated) {
            return redirect()->back()->with('error', 'That category already has a budget this month.');
        }

        return redirect()->back()->with('success', 'Budget created from recommendation');
    }
}
