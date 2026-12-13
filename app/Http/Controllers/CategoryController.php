<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Transaction;
use App\Support\CategoryIcons;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CategoryController extends Controller
{
    use AuthorizesRequests;

    public function index()
    {
        $categories = Category::where(function ($q) {
            $q->whereNull('user_id')->orWhere('user_id', auth()->id());
        })
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->unique(function ($category) {
                return $category->name.'-'.$category->type;
            })
            ->groupBy('type');

        // Per-category usage for this user: all-time transaction count and
        // this month's total, split by account currency (amounts in cents).
        $monthStart = now()->startOfMonth()->toDateString();
        $usage = Transaction::query()
            ->join('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->where('transactions.user_id', auth()->id())
            ->whereNotNull('transactions.category_id')
            // This month's total is spending less refunds (or income, for income categories).
            ->selectRaw('transactions.category_id, accounts.currency, COUNT(*) as cnt,
                SUM(CASE WHEN transactions.transaction_date >= ? THEN '.Transaction::sqlSpent().' ELSE 0 END) as month_total', [$monthStart])
            ->groupBy('transactions.category_id', 'accounts.currency')
            ->get()
            ->groupBy('category_id');

        $withUsage = fn ($list) => $list->values()->map(function (Category $category) use ($usage) {
            $rows = $usage->get($category->id, collect());
            $category->setAttribute('transactions_count', (int) $rows->sum('cnt'));
            $category->setAttribute('month_totals', $rows
                // Refunds can outweigh a category's spending: nothing to show then.
                ->filter(fn ($r) => (int) $r->month_total > 0)
                ->sortByDesc('month_total')
                ->map(fn ($r) => ['currency' => $r->currency, 'amount' => ((int) $r->month_total) / 100])
                ->values());

            return $category;
        });

        return Inertia::render('categories/Index', [
            'incomeCategories' => $withUsage($categories->get('income', collect())),
            'expenseCategories' => $withUsage($categories->get('expense', collect())),
            'monthLabel' => now()->format('F'),
        ]);
    }

    public function create()
    {
        return Inertia::render('categories/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:income,expense',
            'color' => 'nullable|string|max:7',
            'icon' => ['nullable', 'string', Rule::in(CategoryIcons::KEYS)],
        ]);

        auth()->user()->categories()->create($validated);

        return redirect()->route('categories.index');
    }

    public function edit(Category $category)
    {
        $this->authorize('update', $category);

        return Inertia::render('categories/Edit', [
            'category' => $category,
        ]);
    }

    public function update(Request $request, Category $category)
    {
        $this->authorize('update', $category);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:income,expense',
            'color' => 'nullable|string|max:7',
            'icon' => ['nullable', 'string', Rule::in(CategoryIcons::KEYS)],
        ]);

        $category->update($validated);

        return redirect()->route('categories.index');
    }

    public function destroy(Category $category)
    {
        $this->authorize('delete', $category);

        $category->update(['is_active' => false]);

        return redirect()->route('categories.index');
    }
}
