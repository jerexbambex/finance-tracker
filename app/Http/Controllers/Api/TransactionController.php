<?php

namespace App\Http\Controllers\Api;

use App\Actions\Transactions\CategorizeTransactions;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\SaveTransaction;
use App\Http\Requests\Api\Transactions\BulkDeleteTransactionRequest;
use App\Http\Requests\Api\Transactions\IndexTransactionRequest;
use App\Http\Requests\Api\Transactions\SaveTransactionRequest;
use App\Http\Resources\Api\TransactionResource;
use App\Models\Transaction;
use App\Services\CategorySuggester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TransactionController extends ApiController
{
    private const RELATIONS = ['account', 'category', 'splits.category', 'tags', 'media'];

    public function index(IndexTransactionRequest $request): JsonResponse
    {
        $filters = $request->validated();

        [$column, $direction] = match ($filters['sort'] ?? null) {
            'date_asc' => ['transaction_date', 'asc'],
            'amount_desc' => ['amount', 'desc'],
            'amount_asc' => ['amount', 'asc'],
            default => ['transaction_date', 'desc'],
        };

        $page = $request->user()->transactions()
            ->with(self::RELATIONS)
            ->withSum('refunds as refunded_cents', 'amount')
            ->when($filters['accountId'] ?? null, fn ($query, $id) => $query->where('account_id', $id))
            ->when($filters['categoryId'] ?? null, fn ($query, $id) => $query->where('category_id', $id))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($filters['currency'] ?? null, fn ($query, $currency) => $query->where('currency', strtoupper($currency)))
            ->when($filters['dateFrom'] ?? null, fn ($query, $date) => $query->whereDate('transaction_date', '>=', $date))
            ->when($filters['dateTo'] ?? null, fn ($query, $date) => $query->whereDate('transaction_date', '<=', $date))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('description', 'like', '%'.$search.'%'))
            // Amounts are stored in cents.
            ->when(isset($filters['amountMin']), fn ($query) => $query->where('amount', '>=', (int) round($filters['amountMin'] * 100)))
            ->when(isset($filters['amountMax']), fn ($query) => $query->where('amount', '<=', (int) round($filters['amountMax'] * 100)))
            ->orderBy($column, $direction)
            ->orderBy('created_at', $direction)
            ->paginate($filters['perPage'] ?? 20);

        return $this->paginated($page, TransactionResource::class, $request);
    }

    public function store(SaveTransactionRequest $request, SaveTransaction $saver): JsonResponse
    {
        $transaction = $saver->handle(
            $request->user(),
            $request->transactionData(),
            tags: $request->tagNames() ?? [],
            splits: $request->splits() ?? [],
            receipt: $request->file('receipt'),
            errorKeys: SaveTransactionRequest::ERROR_KEYS,
        );

        return response()->apiSuccess($this->present($transaction, $request), status: 201);
    }

    public function show(Request $request, string $transaction): JsonResponse
    {
        return response()->apiSuccess($this->present($request->user()->transactions()->findOrFail($transaction), $request));
    }

    public function update(SaveTransactionRequest $request, string $transaction, SaveTransaction $saver): JsonResponse
    {
        $transaction = $request->user()->transactions()->findOrFail($transaction);

        // Transfers are two linked rows; they are edited through their own endpoints.
        abort_if($transaction->type === 'transfer', 403, 'Transfers cannot be edited here.');
        // It only corrects a balance; saving it as income or spending would change what it is.
        abort_if($transaction->type === 'adjustment', 403, 'Balance adjustments cannot be edited. Delete it instead.');
        abort_if($transaction->type === 'opening', 403, 'Opening balances are set with PUT /accounts/{id}/opening-balance.');

        $transaction = $saver->handle(
            $request->user(),
            $request->transactionData(),
            $transaction,
            tags: $request->tagNames(),
            splits: $request->splits(),
            receipt: $request->file('receipt'),
            errorKeys: SaveTransactionRequest::ERROR_KEYS,
        );

        return response()->apiSuccess($this->present($transaction, $request));
    }

    public function destroy(Request $request, string $transaction, DeleteTransaction $deleter): JsonResponse
    {
        $deleter->handle($request->user(), $request->user()->transactions()->findOrFail($transaction));

        return response()->apiSuccess(message: 'Transaction deleted.');
    }

    /** Deletes the user's transactions among the ids; others are ignored. */
    public function bulkDestroy(BulkDeleteTransactionRequest $request, DeleteTransaction $deleter): JsonResponse
    {
        $user = $request->user();
        $transactions = $user->transactions()->whereIn('id', $request->validated('ids'))->get();

        // Both legs of a transfer go together, so a pair in the list is deleted once.
        DB::transaction(fn () => $transactions->each(function (Transaction $transaction) use ($user, $deleter) {
            if (Transaction::whereKey($transaction->id)->exists()) {
                $deleter->handle($user, $transaction);
            }
        }));

        return response()->apiSuccess(['deleted' => $transactions->count()], 'Transactions deleted.');
    }

    /** Moves up to 200 transactions into one category. Split transactions are skipped. */
    public function bulkCategorize(Request $request, CategorizeTransactions $categorize): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'uuid', Rule::exists('transactions', 'id')->where('user_id', $request->user()->id)],
            'categoryId' => ['required', 'uuid', Rule::exists('categories', 'id')->where(fn ($query) => $query->where('user_id', $request->user()->id)->orWhereNull('user_id'))],
        ]);

        return response()->apiSuccess($categorize->handle($request->user(), $validated['ids'], $validated['categoryId']));
    }

    /** The category the user last used for a similar description, to pre-fill quick entry. */
    public function suggestCategory(Request $request, CategorySuggester $suggester): JsonResponse
    {
        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:income,expense,refund'],
        ]);

        $suggestion = $suggester->suggest($request->user(), $validated['description'], $validated['type']);

        return response()->apiSuccess([
            'suggestion' => $suggestion === null ? null : [
                'categoryId' => $suggestion['category_id'],
                'matched' => $suggestion['matched'],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Transaction $transaction, Request $request): array
    {
        $transaction = $transaction->fresh([...self::RELATIONS, 'refundOf', 'refunds'])
            ->loadSum('refunds as refunded_cents', 'amount');

        return TransactionResource::make($transaction)->resolve($request);
    }
}
