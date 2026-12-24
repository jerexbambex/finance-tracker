<?php

namespace App\Actions\Transactions;

use App\Actions\Bills\RecordBillPayment;
use App\Actions\Receipts\AttachReceipt;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\Reminder;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetAlerts;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Creates or edits an income/expense transaction with its splits, tags and
 * receipt, then re-checks the budgets it touched. Transfers have their own
 * flow (TransferController) and are never saved here.
 *
 * The caller has already checked that the account and categories are the
 * user's (see ScopesOwnership).
 */
class SaveTransaction
{
    public function __construct(private BudgetAlerts $alerts, private AttachReceipt $attachReceipt, private RecordBillPayment $billPayment) {}

    /**
     * @param  array{account_id: string, category_id?: ?string, type: string, amount: float|int|string, description: string, transaction_date: mixed, notes?: ?string}  $data
     * @param  list<string>|null  $tags  Tag names; null leaves an edited transaction's tags as they are.
     * @param  list<array{category_id: string, amount: float|int|string, description?: ?string}>|null  $splits  Null leaves an edited transaction's splits as they are; an empty list removes them.
     * @param  array<string, string>  $errorKeys  How the caller names the fields, for validation errors (the API's are camelCase).
     *
     * $data['refund_of_id'] links a refund to the purchase it gives money back
     * on; left out, an edited refund keeps its link. A neutral transaction
     * needs $data['transfer_direction'] and $data['neutral_kind']; left out,
     * an edited one keeps its own.
     *
     * $bill records it as that bill's payment, in the same database
     * transaction: if the bill is already paid (BillAlreadyPaid), nothing is
     * saved. See RecordBillPayment.
     */
    public function handle(
        User $user,
        array $data,
        ?Transaction $transaction = null,
        ?array $tags = null,
        ?array $splits = null,
        ?UploadedFile $receipt = null,
        array $errorKeys = [],
        Reminder|RecurringTransaction|null $bill = null,
    ): Transaction {
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$errorKeys[$field] ?? $field => $message]);
        // Where the money counted before an edit, so those budgets are re-checked too
        // (a recategorised expense lowers the old category's spend).
        $before = $transaction ? $this->budgetPairs($transaction) : [];

        $account = Account::where('user_id', $user->id)->findOrFail($data['account_id']);

        $fields = collect($data)
            ->only(['account_id', 'category_id', 'type', 'amount', 'description', 'transaction_date', 'notes'])
            ->put('currency', $account->currency)
            // Saved as income or spending, whose sign is the type: never keep a
            // direction, which only transfers, openings, adjustments and neutral rows use.
            ->put('transfer_direction', null)
            ->put('neutral_kind', null)
            ->merge($data['type'] === 'neutral' ? $this->neutralFields($data, $transaction, $fail) : [])
            ->all();

        // Atomic: the row, the observer's balance change, splits and tags commit together.
        // Retried on deadlock: a refund locks itself then its purchase, while
        // deleting a purchase locks it then (via the foreign key) its refunds.
        $transaction = DB::transaction(function () use ($user, $data, $fields, $transaction, $tags, $splits, $fail, $bill, $errorKeys) {
            // Checked under row locks, so two refunds saved at once can't
            // together give back more than the purchase cost.
            $this->guardRefundedPurchase($transaction, $fields, $fail);
            $fields = $this->linkPurchase($user, $data, $fields, $transaction, $fail);

            if ($transaction === null) {
                $transaction = $user->transactions()->create($fields);
            } else {
                $transaction->update($fields);
            }

            // A refund goes back to one category: never split, even when the
            // request left the splits out (which would otherwise keep them).
            // Neutral money has no category to split between.
            if (in_array($fields['type'], ['refund', 'neutral'], true)) {
                $splits = [];
            }

            if ($splits !== null) {
                $transaction->splits()->delete();

                foreach ($splits as $split) {
                    $transaction->splits()->create($split);
                }
            }

            if ($tags !== null) {
                $tagIds = collect($tags)
                    ->map(fn ($name) => trim((string) $name))
                    ->filter()
                    ->unique()
                    ->map(fn (string $name) => Tag::firstOrCreate(['user_id' => $user->id, 'name' => $name], ['color' => '#6b7280'])->id);

                $transaction->tags()->sync($tagIds->all());
            }

            if ($bill !== null) {
                $this->billPayment->handle($transaction, $bill, $errorKeys);
            }

            return $transaction;
        }, attempts: 3);

        // Stored outside the database transaction: it's a file, not balance-critical.
        if ($receipt !== null) {
            $this->attachReceipt->handle($transaction, $receipt);
        }

        $transaction->unsetRelation('splits');
        // Saved by now: an alert that fails to send (mail down, say) must not
        // turn a saved transaction into an error.
        try {
            $this->alerts->checkMany($user, [...$before, ...$this->budgetPairs($transaction)]);
        } catch (Throwable $e) {
            report($e);
        }

        return $transaction;
    }

    /**
     * Which way neutral money went and why it's neutral. It is filed under no
     * category: those are for income and spending.
     *
     * @param  array<string, mixed>  $data
     * @return array{transfer_direction: string, neutral_kind: string, category_id: null}
     */
    private function neutralFields(array $data, ?Transaction $transaction, Closure $fail): array
    {
        $current = $transaction?->type === 'neutral' ? $transaction : null;
        $direction = ($data['transfer_direction'] ?? null) ?: $current?->transfer_direction;
        $kind = ($data['neutral_kind'] ?? null) ?: $current?->neutral_kind;

        if (! $direction) {
            $fail('transfer_direction', 'Say whether the money came in or went out.');
        }
        if (! $kind) {
            $fail('neutral_kind', "Say why it isn't income or spending.");
        }
        // Only money in waits to be confirmed as income.
        if ($kind === Transaction::UNCONFIRMED && $direction === 'out') {
            $fail('neutral_kind', "Say why it isn't spending.");
        }

        return ['transfer_direction' => $direction, 'neutral_kind' => $kind, 'category_id' => null];
    }

    /**
     * A purchase with refunds linked to it must stay something they can be
     * refunds of: an expense, in their currency, dated no later than they
     * are, costing at least what they give back.
     *
     * @param  array<string, mixed>  $fields
     */
    private function guardRefundedPurchase(?Transaction $transaction, array $fields, Closure $fail): void
    {
        if ($transaction === null) {
            return;
        }

        // Lock the row first, and read its refunds with a locking read: a
        // plain read here would fix MySQL's snapshot (REPEATABLE READ) before
        // the lock, and miss a refund another request has just committed.
        Transaction::whereKey($transaction->id)->lockForUpdate()->first();
        $refunds = $transaction->refunds()->lockForUpdate()->get(['amount', 'currency', 'transaction_date']);
        if ($refunds->isEmpty()) {
            return;
        }
        $refunded = $refunds->sum('amount');
        $currency = $transaction->currency;

        if ($fields['type'] !== 'expense') {
            $fail('type', 'Refunds are linked to this purchase. Unlink them before changing its type.');
        }
        if ($fields['currency'] !== $currency) {
            $fail('account_id', "Its refunds are in {$currency}: keep it in a {$currency} account.");
        }
        if (round((float) $fields['amount'], 2) < round($refunded, 2)) {
            $fail('amount', "{$currency} ".number_format($refunded, 2).' of this purchase has been refunded: it can\'t cost less.');
        }
        $firstRefund = $refunds->min(fn ($r) => $r->transaction_date->toDateString());
        if (Carbon::parse($fields['transaction_date'])->toDateString() > $firstRefund) {
            $fail('transaction_date', "It was refunded on {$firstRefund}, so it can't be dated later.");
        }
    }

    /**
     * Links a refund to its purchase (or keeps or drops the link): the purchase
     * must be one of the user's expenses in the same currency, dated no later
     * than the refund, with enough left to refund. A refund with no category
     * takes the purchase's.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function linkPurchase(User $user, array $data, array $fields, ?Transaction $transaction, Closure $fail): array
    {
        if ($fields['type'] !== 'refund') {
            if (! empty($data['refund_of_id'])) {
                $fail('refund_of_id', 'Only a refund can be linked to a purchase.');
            }

            return ['refund_of_id' => null] + $fields;
        }

        $purchaseId = array_key_exists('refund_of_id', $data) ? $data['refund_of_id'] : $transaction?->refund_of_id;
        $fields['refund_of_id'] = $purchaseId ?: null;
        if (! $purchaseId) {
            return $fields;
        }

        $purchase = $user->transactions()->whereKey($purchaseId)->lockForUpdate()->first();
        if (! $purchase || $purchase->type !== 'expense' || $purchase->id === $transaction?->id) {
            $fail('refund_of_id', 'Choose one of your purchases (an expense) for this refund.');
        }
        if ($purchase->currency !== $fields['currency']) {
            $fail('account_id', "The purchase was in {$purchase->currency}: the refund goes to a {$purchase->currency} account.");
        }
        $purchaseDate = $purchase->transaction_date->toDateString();
        if (Carbon::parse($fields['transaction_date'])->toDateString() < $purchaseDate) {
            $fail('transaction_date', "The purchase was on {$purchaseDate}: a refund can't come before it.");
        }

        // A locking read, for the same reason as in guardRefundedPurchase().
        $refunded = (int) $purchase->refunds()
            ->when($transaction, fn ($q) => $q->whereKeyNot($transaction->id))
            ->lockForUpdate()
            ->get(['amount'])
            ->sum(fn ($r) => (int) $r->getAttributes()['amount']);
        $left = round($purchase->amount - $refunded / 100, 2);
        if (round((float) $fields['amount'], 2) > $left) {
            $fail('amount', $left > 0
                ? "Only {$purchase->currency} ".number_format($left, 2).' of this purchase is left to refund.'
                : 'This purchase has already been refunded in full.');
        }

        if (empty($fields['category_id'])) {
            // A split purchase has no one category to hand down: the refund
            // would come off nobody's spending.
            if ($purchase->splits()->exists()) {
                $fail('category_id', 'The purchase is split: choose which category this refund goes back to.');
            }
            $fields['category_id'] = $purchase->category_id;
        }

        return $fields;
    }

    /**
     * The (category, date) pairs whose budgets this transaction counts
     * towards: each split's category, or the transaction's own.
     *
     * @return list<array{0: ?string, 1: mixed}>
     */
    private function budgetPairs(Transaction $transaction): array
    {
        // A refund counts too: moving or shrinking one raises its category's spend.
        if (! in_array($transaction->type, Transaction::SPENDING_TYPES, true)) {
            return [];
        }

        $transaction->loadMissing('splits');

        return $transaction->splits->isNotEmpty()
            ? $transaction->splits->map(fn ($split) => [$split->category_id, $transaction->transaction_date])->all()
            : [[$transaction->category_id, $transaction->transaction_date]];
    }
}
