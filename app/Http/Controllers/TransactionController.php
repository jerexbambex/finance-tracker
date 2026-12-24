<?php

namespace App\Http\Controllers;

use App\Actions\Receipts\AttachReceipt;
use App\Actions\Transactions\CategorizeTransactions;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\SaveTransaction;
use App\Http\Controllers\Concerns\ScopesOwnership;
use App\Models\Category;
use App\Models\SavedFilter;
use App\Models\Transaction;
use App\Rules\RefundCategory;
use App\Services\CategorySuggester;
use App\Services\TransactionList;
use App\Support\ReceiptUpload;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransactionController extends Controller
{
    use AuthorizesRequests, ScopesOwnership;

    public function index(Request $request, TransactionList $list)
    {
        $user = $request->user();

        // Load saved filter if requested
        if ($request->filter_id) {
            $savedFilter = $user->savedFilters()->find($request->filter_id);
            if ($savedFilter) {
                $request->merge($savedFilter->filters);
            }
        }

        // The list opens on the last 28 days, like a bank app. Explicit dates
        // are a custom range; otherwise a preset picks the start date.
        $filters = $request->only(['account_id', 'category_id', 'type', 'currency', 'date_from', 'date_to', 'search', 'amount_min', 'amount_max', 'sort']);
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $range = 'custom';
        } else {
            $range = in_array($request->query('range'), TransactionList::RANGES, true) ? $request->query('range') : TransactionList::DEFAULT_RANGE;
            $filters['date_from'] = $list->rangeStart($range, $user->timezone);
        }

        $perPage = in_array((int) $request->query('per_page'), [10, 20, 50, 100], true)
            ? (int) $request->query('per_page')
            : 50;

        $query = $list->query($user, $filters);

        return Inertia::render('transactions/Index', [
            // "Load older" continues after the last row shown (a cursor), so
            // every batch costs the same however far back it goes.
            'transactions' => Inertia::scroll(function () use ($query, $list, $perPage) {
                $page = (clone $query)
                    ->with(['account', 'category', 'splits.category'])
                    ->cursorPaginate($perPage)
                    ->withQueryString();
                $list->withRefundTotals($page->getCollection());

                return $page;
            }),
            // Counting every match is the slow part on a long history: it
            // arrives after the list rather than holding it up.
            'total' => Inertia::defer(fn () => (clone $query)->reorder()->count()),
            'range' => $range,
            'accounts' => $user->accounts()->where('is_active', true)->get(),
            'categories' => Category::where(function ($q) use ($user) {
                $q->whereNull('user_id')->orWhere('user_id', $user->id);
            })->where('is_active', true)->get(),
            'currencies' => $user->accounts()
                ->where('is_active', true)
                ->pluck('currency')
                ->filter()
                ->unique()
                ->values()
                ->whenEmpty(fn ($c) => $c->push('USD'))
                ->all(),
            'filters' => $request->only(['account_id', 'category_id', 'type', 'currency', 'date_from', 'date_to', 'search', 'sort', 'per_page', 'range']),
            'savedFilters' => $user->savedFilters()->where('type', 'transaction')->get(),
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
            'receipt' => ReceiptUpload::rules(required: false),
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
            // Neutral stays neutral, or is said to be income or spending; the form can't make one.
            'type' => ['required', 'string', Rule::in(['income', 'expense', 'refund', ...($transaction->type === 'neutral' ? ['neutral'] : [])])],
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:255',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string',
            'receipt' => ReceiptUpload::rules(required: false),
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

    /** "Attach receipt" on a scanned receipt's match: the receipt goes on the recorded transaction. */
    public function attachReceipt(Request $request, Transaction $transaction, AttachReceipt $attacher)
    {
        $this->authorize('update', $transaction);
        $request->validate(['receipt' => ReceiptUpload::rules()]);
        abort_unless(in_array($transaction->type, ['income', 'expense', 'refund'], true), 422, 'Receipts go on income, expenses and refunds.');

        $attacher->handle($transaction, $request->file('receipt'));

        return redirect()->route('transactions.show', $transaction)->with('success', 'Receipt attached.');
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
