<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesOwnership;
use App\Models\Category;
use App\Models\RecurringTransaction;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RecurringTransactionController extends Controller
{
    use AuthorizesRequests, ScopesOwnership;

    public function index()
    {
        $recurringTransactions = auth()->user()->recurringTransactions()
            ->with(['account', 'category'])
            ->orderBy('is_active', 'desc')
            ->orderBy('next_due_date')
            ->get();

        // What each schedule costs (or earns) per month, so the page can
        // total them per currency without knowing the frequency rules.
        $recurringTransactions->each(function (RecurringTransaction $r) {
            $r->setAttribute('monthly_equivalent', $r->monthlyEquivalent());
        });

        return Inertia::render('recurring-transactions/Index', [
            'recurringTransactions' => $recurringTransactions,
        ]);
    }

    public function create()
    {
        $accounts = auth()->user()->accounts()->where('is_active', true)->get();
        $categories = Category::where(function ($q) {
            $q->whereNull('user_id')->orWhere('user_id', auth()->id());
        })->where('is_active', true)->get();

        return Inertia::render('recurring-transactions/Create', [
            'accounts' => $accounts,
            'categories' => $categories,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'account_id' => ['required', $this->ownedAccountExists()],
            'category_id' => ['nullable', $this->ownedCategoryExists()],
            'type' => 'required|in:income,expense',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:255',
            'frequency' => 'required|in:daily,weekly,biweekly,monthly,quarterly,yearly',
            'next_due_date' => 'required|date',
        ]);

        // Mutator handles conversion
        auth()->user()->recurringTransactions()->create($validated);

        return redirect()->route('recurring-transactions.index');
    }

    public function edit(RecurringTransaction $recurringTransaction)
    {
        $this->authorize('update', $recurringTransaction);

        $accounts = auth()->user()->accounts()->where('is_active', true)->get();
        $categories = Category::where(function ($q) {
            $q->whereNull('user_id')->orWhere('user_id', auth()->id());
        })->where('is_active', true)->get();

        return Inertia::render('recurring-transactions/Edit', [
            'recurringTransaction' => $recurringTransaction,
            'accounts' => $accounts,
            'categories' => $categories,
        ]);
    }

    public function update(Request $request, RecurringTransaction $recurringTransaction)
    {
        $this->authorize('update', $recurringTransaction);

        $validated = $request->validate([
            'account_id' => ['required', $this->ownedAccountExists()],
            'category_id' => ['nullable', $this->ownedCategoryExists()],
            'type' => 'required|in:income,expense',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:255',
            'frequency' => 'required|in:daily,weekly,biweekly,monthly,quarterly,yearly',
            'next_due_date' => 'required|date',
            'is_active' => 'boolean',
        ]);

        // Mutator handles conversion
        $recurringTransaction->update($validated);

        return redirect()->route('recurring-transactions.index');
    }

    /**
     * Pause or resume a schedule. update() needs the whole record, so the
     * list's switch has its own endpoint.
     */
    public function toggle(RecurringTransaction $recurringTransaction)
    {
        $this->authorize('update', $recurringTransaction);

        $recurringTransaction->update(['is_active' => ! $recurringTransaction->is_active]);

        return back();
    }

    public function destroy(RecurringTransaction $recurringTransaction)
    {
        $this->authorize('delete', $recurringTransaction);

        $recurringTransaction->delete();

        return redirect()->route('recurring-transactions.index');
    }
}
