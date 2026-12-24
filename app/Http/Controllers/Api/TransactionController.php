<?php

namespace App\Http\Controllers\Api;

use App\Actions\Bills\RecordBillPayment;
use App\Actions\Receipts\AttachReceipt;
use App\Actions\Transactions\CategorizeTransactions;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\SaveTransaction;
use App\Exceptions\BillAlreadyPaid;
use App\Http\Requests\Api\Transactions\BulkDeleteTransactionRequest;
use App\Http\Requests\Api\Transactions\IndexTransactionRequest;
use App\Http\Requests\Api\Transactions\SaveTransactionRequest;
use App\Http\Resources\Api\TransactionResource;
use App\Models\RecurringTransaction;
use App\Models\Reminder;
use App\Models\Transaction;
use App\Services\Bills\BillMatcher;
use App\Services\CategorySuggester;
use App\Services\TransactionList;
use App\Support\Api\CamelKeys;
use App\Support\ReceiptUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TransactionController extends ApiController
{
    private const RELATIONS = ['account', 'category', 'splits.category', 'tags', 'media'];

    public function index(IndexTransactionRequest $request, TransactionList $list): JsonResponse
    {
        $filters = $request->validated();

        $query = $list->query($request->user(), [
            'account_id' => $filters['accountId'] ?? null,
            'category_id' => $filters['categoryId'] ?? null,
            'type' => $filters['type'] ?? null,
            'neutral_kind' => $filters['neutralKind'] ?? null,
            'currency' => $filters['currency'] ?? null,
            'date_from' => isset($filters['range'])
                ? $list->rangeStart($filters['range'], $request->user()->timezone)
                : $filters['dateFrom'] ?? null,
            'date_to' => $filters['dateTo'] ?? null,
            'search' => $filters['search'] ?? null,
            'amount_min' => $filters['amountMin'] ?? null,
            'amount_max' => $filters['amountMax'] ?? null,
            'sort' => $filters['sort'] ?? null,
        ])->with(self::RELATIONS);

        $perPage = $filters['perPage'] ?? 20;

        // Cursor paging: each page continues after the last one, at the same
        // cost however far back, and skips counting every match.
        if ($request->has('cursor')) {
            $page = $query->cursorPaginate($perPage, cursor: $filters['cursor'] ?? null);
            $list->withRefundTotals($page->getCollection());

            return response()->apiSuccess(
                TransactionResource::collection($page->getCollection())->resolve($request),
                pagination: [
                    'perPage' => $page->perPage(),
                    'nextCursor' => $page->nextCursor()?->encode(),
                    'hasMore' => $page->hasMorePages(),
                ],
            );
        }

        $page = $query->paginate($perPage);
        $list->withRefundTotals($page->getCollection());

        return $this->paginated($page, TransactionResource::class, $request);
    }

    public function store(SaveTransactionRequest $request, SaveTransaction $saver): JsonResponse
    {
        try {
            $transaction = $saver->handle(
                $request->user(),
                $request->transactionData(),
                tags: $request->tagNames() ?? [],
                splits: $request->splits() ?? [],
                receipt: $request->file('receipt'),
                errorKeys: SaveTransactionRequest::ERROR_KEYS,
                bill: $request->bill(),
            );
        } catch (BillAlreadyPaid $e) {
            return $this->alreadyPaid($e, $request);
        }

        return response()->apiSuccess($this->present($transaction, $request), status: 201);
    }

    /**
     * Bills a transaction about to be added may pay, and bills already
     * recorded around then that it may be a second copy of. Suggestions
     * only: nothing is linked.
     */
    public function billMatches(Request $request, BillMatcher $matcher): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            // The transaction itself, when it's already saved.
            'exceptId' => ['nullable', 'uuid'],
        ]);

        return response()->apiSuccess(CamelKeys::apply($matcher->forTransaction(
            $request->user(),
            $validated['type'],
            (float) $validated['amount'],
            Carbon::parse($validated['date']),
            $validated['description'],
            $validated['exceptId'] ?? null,
        )));
    }

    /** Records a saved transaction as a bill's payment. See RecordBillPayment. */
    public function bill(Request $request, string $transaction, RecordBillPayment $billPayment): JsonResponse
    {
        $record = $request->user()->transactions()->findOrFail($transaction);
        $userId = $request->user()->id;
        $validated = $request->validate([
            'reminderId' => ['required_without:recurringTransactionId', 'prohibits:recurringTransactionId', 'nullable', 'uuid', Rule::exists('reminders', 'id')->where('user_id', $userId)],
            'recurringTransactionId' => ['required_without:reminderId', 'nullable', 'uuid', Rule::exists('recurring_transactions', 'id')->where('user_id', $userId)],
        ]);

        if (! in_array($record->type, ['income', 'expense'], true)) {
            return response()->apiError('Only income and expenses can pay a bill.', 422, ['reminderId' => ['Only income and expenses can pay a bill.']]);
        }

        $bill = isset($validated['reminderId'])
            ? Reminder::findOrFail($validated['reminderId'])
            : RecurringTransaction::findOrFail($validated['recurringTransactionId']);

        try {
            $billPayment->handle($record, $bill, SaveTransactionRequest::ERROR_KEYS);
        } catch (BillAlreadyPaid $e) {
            return $this->alreadyPaid($e, $request);
        }

        return response()->apiSuccess($this->present($record, $request), 'Recorded as the bill\'s payment.');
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

    /** Puts a receipt on a recorded income, expense or refund, replacing any it had. */
    public function receipt(Request $request, string $transaction, AttachReceipt $attacher): JsonResponse
    {
        $record = $request->user()->transactions()->findOrFail($transaction);
        $request->validate(['receipt' => ReceiptUpload::rules()]);

        if (! in_array($record->type, ['income', 'expense', 'refund'], true)) {
            return response()->apiError('Receipts go on income, expenses and refunds.', 422, ['receipt' => ['Receipts go on income, expenses and refunds.']]);
        }

        $attacher->handle($record, $request->file('receipt'));

        return response()->apiSuccess($this->present($record, $request), 'Receipt attached.');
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

    /** 409 naming the payment already recorded: a retried request learns it went through. */
    private function alreadyPaid(BillAlreadyPaid $e, Request $request): JsonResponse
    {
        return response()->apiError($e->getMessage(), 409, data: $this->present($e->payment, $request));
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
