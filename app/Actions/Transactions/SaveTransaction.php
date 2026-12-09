<?php

namespace App\Actions\Transactions;

use App\Models\Account;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetAlerts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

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
    public function __construct(private BudgetAlerts $alerts) {}

    /**
     * @param  array{account_id: string, category_id?: ?string, type: string, amount: float|int|string, description: string, transaction_date: mixed, notes?: ?string}  $data
     * @param  list<string>|null  $tags  Tag names; null leaves an edited transaction's tags as they are.
     * @param  list<array{category_id: string, amount: float|int|string, description?: ?string}>|null  $splits  Null leaves an edited transaction's splits as they are; an empty list removes them.
     */
    public function handle(
        User $user,
        array $data,
        ?Transaction $transaction = null,
        ?array $tags = null,
        ?array $splits = null,
        ?UploadedFile $receipt = null,
    ): Transaction {
        // Where the money counted before an edit, so those budgets are re-checked too
        // (a recategorised expense lowers the old category's spend).
        $before = $transaction ? $this->budgetPairs($transaction) : [];

        $account = Account::where('user_id', $user->id)->findOrFail($data['account_id']);

        $fields = collect($data)
            ->only(['account_id', 'category_id', 'type', 'amount', 'description', 'transaction_date', 'notes'])
            ->put('currency', $account->currency)
            // Saved as income or spending, whose sign is the type: never keep a
            // direction, which only transfers, openings and adjustments use.
            ->put('transfer_direction', null)
            ->all();

        // Atomic: the row, the observer's balance change, splits and tags commit together.
        $transaction = DB::transaction(function () use ($user, $fields, $transaction, $tags, $splits) {
            if ($transaction === null) {
                $transaction = $user->transactions()->create($fields);
            } else {
                $transaction->update($fields);
            }

            // A refund goes back to one category: never split, even when the
            // request left the splits out (which would otherwise keep them).
            if ($fields['type'] === 'refund') {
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

            return $transaction;
        });

        // Stored outside the database transaction: it's a file, not balance-critical.
        if ($receipt !== null) {
            $transaction->clearMediaCollection('receipts');
            $transaction->addMedia($receipt)->toMediaCollection('receipts');
        }

        $transaction->unsetRelation('splits');
        $this->alerts->checkMany($user, [...$before, ...$this->budgetPairs($transaction)]);

        return $transaction;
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
