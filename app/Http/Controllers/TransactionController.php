<?php

namespace App\Http\Controllers;

use App\Actions\Transactions\CategorizeTransactions;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\SaveTransaction;
use App\Http\Controllers\Concerns\ScopesOwnership;
use App\Models\Category;
use App\Models\SavedFilter;
use App\Models\Transaction;
use App\Rules\RefundCategory;
use App\Services\CategorySuggester;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransactionController extends Controller
{
    use AuthorizesRequests, ScopesOwnership;

    public function index(Request $request)
    {
        $query = auth()->user()->transactions()
            ->with(['account', 'category', 'splits.category'])
            // For the "refunded" badge on purchases (cents).
            ->withSum('refunds as refunded_cents', 'amount');

        // Load saved filter if requested
        if ($request->filter_id) {
            $savedFilter = auth()->user()->savedFilters()->find($request->filter_id);
            if ($savedFilter) {
                $request->merge($savedFilter->filters);
            }
        }

        // Apply filters using when() for cleaner code
        $query->when($request->account_id, fn ($q) => $q->where('account_id', $request->account_id))
            ->when($request->category_id, fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->type, fn ($q) => $q->where('type', $request->type))
            ->when($request->currency, fn ($q) => $q->where(function ($sub) use ($request) {
                $sub->where('transactions.currency', $request->currency)
                    ->orWhereHas('account', fn ($aq) => $aq->where('currency', $request->currency));
            }))
            ->when($request->date_from, fn ($q) => $q->whereDate('transaction_date', '>=', $request->date_from))
            ->when($request->date_to, fn ($q) => $q->whereDate('transaction_date', '<=', $request->date_to))
            ->when($request->search, fn ($q) => $q->where('description', 'like', '%'.$request->search.'%'))
            ->when($request->amount_min, fn ($q) => $q->whereRaw('amount >= ?', [$request->amount_min * 100]))
            ->when($request->amount_max, fn ($q) => $q->whereRaw('amount <= ?', [$request->amount_max * 100]));

        // Sorting happens in SQL so it spans every page, not just the 20 rows shown.
        [$sortColumn, $sortDirection] = match ($request->query('sort')) {
            'date_asc' => ['transaction_date', 'asc'],
            'amount_desc' => ['amount', 'desc'],
            'amount_asc' => ['amount', 'asc'],
            default => ['transaction_date', 'desc'],
        };
        $query->orderBy($sortColumn, $sortDirection)->orderBy('created_at', $sortDirection);

        $perPage = in_array((int) $request->query('per_page'), [10, 20, 50, 100], true)
            ? (int) $request->query('per_page')
            : 20;

        $transactions = $query->paginate($perPage)->withQueryString();

        $accounts = auth()->user()->accounts()->where('is_active', true)->get();
        $categories = Category::where(function ($q) {
            $q->whereNull('user_id')->orWhere('user_id', auth()->id());
        })->where('is_active', true)->get();
        $currencies = auth()->user()->accounts()
            ->where('is_active', true)
            ->pluck('currency')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($currencies)) {
            $currencies = ['USD'];
        }

        $savedFilters = auth()->user()->savedFilters()
            ->where('type', 'transaction')
            ->get();

        return Inertia::render('transactions/Index', [
            'transactions' => $transactions,
            'accounts' => $accounts,
            'categories' => $categories,
            'currencies' => $currencies,
            'filters' => $request->only(['account_id', 'category_id', 'type', 'currency', 'date_from', 'date_to', 'search', 'sort', 'per_page']),
            'savedFilters' => $savedFilters,
        ]);
    }

    public function create(Request $request)
    {
        $accounts = auth()->user()->accounts()->where('is_active', true)->get();
        $categories = Category::where(function ($q) {
            $q->whereNull('user_id')->orWhere('user_id', auth()->id());
        })->where('is_active', true)->get();

        // ?duplicate_id= prefills the form from one of the user's own
        // income/expense transactions (transfers have their own form).
        $duplicate = null;
        if ($request->filled('duplicate_id')) {
            $source = auth()->user()->transactions()
                ->whereIn('type', ['income', 'expense', 'refund'])
                ->with(['tags', 'splits'])
                ->find($request->input('duplicate_id'));

            if ($source) {
                $duplicate = [
                    'account_id' => $source->account_id,
                    'category_id' => $source->category_id,
                    'type' => $source->type,
                    'amount' => $source->amount,
                    'description' => $source->description,
                    'notes' => $source->notes,
                    'tags' => $source->tags->pluck('name')->implode(', '),
                    'splits' => $source->splits->map(fn ($split) => [
                        'category_id' => $split->category_id,
                        'amount' => $split->amount,
                        'description' => $split->description ?? '',
                    ])->values(),
                ];
            }
        }

        // ?refund_of= starts a refund of one of the user's purchases.
        $refundOf = null;
        if ($request->filled('refund_of')) {
            $purchase = auth()->user()->transactions()->where('type', 'expense')->find($request->input('refund_of'));
            $refundOf = $purchase ? $this->purchaseSummary($purchase) : null;
            // Nothing left to refund: open a plain form rather than one that can't be saved.
            if ($refundOf !== null && $refundOf['left'] <= 0) {
                $refundOf = null;
            }
        }

        return Inertia::render('transactions/Create', [
            'accounts' => $accounts,
            'categories' => $categories,
            'duplicate' => $duplicate,
            'refundOf' => $refundOf,
        ]);
    }

    public function store(Request $request, SaveTransaction $saver)
    {
        $validated = $request->validate([
            'account_id' => ['required', $this->ownedAccountExists()],
            'category_id' => ['nullable', $this->ownedCategoryExists(), new RefundCategory($request->input('type'))],
            // A refund is money back on spending: filed under the category it came from, not split.
            'type' => 'required|string|in:income,expense,refund',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:255',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'tags' => 'nullable|string',
            'is_split' => 'nullable|boolean',
            'splits' => 'nullable|array|prohibited_if:type,refund',
            // The purchase a refund gives money back on; SaveTransaction checks it.
            'refund_of_id' => 'nullable|uuid',
            'splits.*.category_id' => ['required', $this->ownedCategoryExists()],
            'splits.*.amount' => 'required|numeric|min:0.01',
            'splits.*.description' => 'nullable|string',
        ]);

        $saver->handle(
            $request->user(),
            $validated,
            tags: $this->tagNames($validated['tags'] ?? null),
            splits: $validated['splits'] ?? [],
            receipt: $request->file('receipt'),
        );

        // A refund recorded from its purchase goes back to the purchase.
        if (! empty($validated['refund_of_id'])) {
            return redirect()->route('transactions.show', $validated['refund_of_id'])->with('success', 'Refund recorded.');
        }

        return redirect()->route('transactions.index');
    }

    public function show(Transaction $transaction)
    {
        $this->authorize('view', $transaction);

        $transaction->load(['account', 'category', 'media', 'splits.category', 'tags', 'refunds' => fn ($q) => $q->orderBy('transaction_date')]);

        return Inertia::render('transactions/Show', [
            'transaction' => $transaction,
            // On a refund, its purchase; on a purchase, what has come back.
            'refundOf' => $transaction->refundOf ? $this->purchaseSummary($transaction->refundOf) : null,
            'refunded' => $transaction->type === 'expense' ? $transaction->refunds->sum('amount') : null,
        ]);
    }

    /**
     * A purchase as the refund forms show it: what it was, and how much of
     * it is left to refund (leaving out the refund being edited).
     *
     * @return array<string, mixed>
     */
    private function purchaseSummary(Transaction $purchase, ?string $except = null): array
    {
        return [
            'id' => $purchase->id,
            'description' => $purchase->description,
            'amount' => $purchase->amount,
            'currency' => $purchase->currency,
            'date' => $purchase->transaction_date->toDateString(),
            'account_id' => $purchase->account_id,
            // A split purchase has no one category to hand down.
            'category_id' => $purchase->splits()->exists() ? null : $purchase->category_id,
            'left' => round($purchase->amount - $purchase->refundedAmount($except), 2),
        ];
    }

    public function edit(Transaction $transaction)
    {
        $this->authorize('update', $transaction);
        // The income/expense form would turn these into income or spending.
        abort_if($transaction->type === 'transfer', 403, 'Transfers cannot be edited. Delete it and record it again.');
        abort_if($transaction->type === 'adjustment', 403, 'Balance adjustments cannot be edited. Delete it instead.');
        // An opening balance is set on its account's page.
        if ($transaction->type === 'opening') {
            return redirect()->route('accounts.edit', $transaction->account_id);
        }

        $accounts = auth()->user()->accounts()->where('is_active', true)->get();
        $categories = Category::where(function ($q) {
            $q->whereNull('user_id')->orWhere('user_id', auth()->id());
        })->where('is_active', true)->get();

        return Inertia::render('transactions/Edit', [
            'transaction' => $transaction->load(['media', 'splits.category', 'tags']),
            'accounts' => $accounts,
            'categories' => $categories,
            'refundOf' => $transaction->refundOf ? $this->purchaseSummary($transaction->refundOf, except: $transaction->id) : null,
        ]);
    }

    public function update(Request $request, Transaction $transaction, SaveTransaction $saver)
    {
        $this->authorize('update', $transaction);

        // Transfers are managed only through TransferController (paired legs);
        // the generic path must not create or convert one-sided transfers.
        abort_if($transaction->type === 'transfer', 403, 'Transfers cannot be edited here.');
        abort_if($transaction->type === 'adjustment', 403, 'Balance adjustments cannot be edited. Delete it instead.');
        abort_if($transaction->type === 'opening', 403, 'Opening balances are set on the account.');

        $validated = $request->validate([
            'account_id' => ['required', $this->ownedAccountExists()],
            'category_id' => ['nullable', $this->ownedCategoryExists(), new RefundCategory($request->input('type'))],
            // A refund is money back on spending: filed under the category it came from, not split.
            'type' => 'required|string|in:income,expense,refund',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:255',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'tags' => 'nullable|string',
            'is_split' => 'nullable|boolean',
            'splits' => 'nullable|array|prohibited_if:type,refund',
            // The purchase a refund gives money back on; SaveTransaction checks it.
            'refund_of_id' => 'nullable|uuid',
            'splits.*.category_id' => ['required', $this->ownedCategoryExists()],
            'splits.*.amount' => 'required|numeric|min:0.01',
            'splits.*.description' => 'nullable|string',
        ]);

        // Splits sent replace the old ones; turning splitting off removes them.
        $splits = ! empty($validated['splits']) ? $validated['splits'] : (empty($validated['is_split']) ? [] : null);

        $saver->handle(
            $request->user(),
            $validated,
            $transaction,
            tags: $this->tagNames($validated['tags'] ?? null),
            splits: $splits,
            receipt: $request->file('receipt'),
        );

        return redirect()->route('transactions.index')->with('success', 'Transaction updated successfully.');
    }

    public function destroy(Request $request, Transaction $transaction, DeleteTransaction $deleter)
    {
        $this->authorize('delete', $transaction);

        $deleter->handle($request->user(), $transaction);

        return redirect()->route('transactions.index');
    }

    /**
     * The web forms send tags as one comma-separated string.
     *
     * @return list<string>
     */
    private function tagNames(?string $tags): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $tags))));
    }

    /**
     * JSON: the category this user last used for a similar description, so
     * the entry forms can pre-fill it.
     */
    public function suggestCategory(Request $request, CategorySuggester $suggester)
    {
        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'type' => 'required|in:income,expense,refund',
        ]);

        return response()->json([
            'suggestion' => $suggester->suggest($request->user(), $validated['description'], $validated['type']),
        ]);
    }

    public function bulkDelete(Request $request, DeleteTransaction $deleter)
    {
        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => ['required', Rule::exists('transactions', 'id')->where('user_id', auth()->id())],
        ]);

        // Same path as the API: one by one so TransactionObserver fires, both
        // legs of a transfer together (a pair in the list is deleted once),
        // budget alerts re-checked for refunds; atomic as a batch.
        $user = $request->user();
        $transactions = $user->transactions()->whereIn('id', $validated['ids'])->get();
        DB::transaction(fn () => $transactions->each(function (Transaction $transaction) use ($user, $deleter) {
            if (Transaction::whereKey($transaction->id)->exists()) {
                $deleter->handle($user, $transaction);
            }
        }));

        return redirect()->back()->with('success', "Deleted {$transactions->count()} transactions");
    }

    public function bulkCategorize(Request $request, CategorizeTransactions $categorize)
    {
        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => ['required', Rule::exists('transactions', 'id')->where('user_id', auth()->id())],
            'category_id' => ['required', $this->ownedCategoryExists()],
        ]);

        ['updated' => $updated, 'skipped' => $skipped] = $categorize->handle($request->user(), $validated['ids'], $validated['category_id']);

        $message = "Updated {$updated} transactions";
        if ($skipped > 0) {
            $message .= " ({$skipped} skipped: split, or a refund the category doesn't fit)";
        }

        return redirect()->back()->with('success', $message);
    }

    public function saveFilter(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'filters' => 'required|array',
        ]);

        auth()->user()->savedFilters()->create([
            'name' => $validated['name'],
            'type' => 'transaction',
            'filters' => $validated['filters'],
        ]);

        return redirect()->back()->with('success', 'Filter saved successfully');
    }

    public function deleteFilter(SavedFilter $filter)
    {
        if ($filter->user_id !== auth()->id()) {
            abort(403);
        }

        $filter->delete();

        return redirect()->back()->with('success', 'Filter deleted');
    }
}
