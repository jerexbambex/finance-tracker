<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a transaction. A transfer is one operation, so deleting either leg
 * deletes both and both balances reverse. Rows are deleted one by one so
 * TransactionObserver sees each.
 */
class DeleteTransaction
{
    public function handle(User $user, Transaction $transaction): void
    {
        DB::transaction(function () use ($user, $transaction) {
            if ($transaction->type === 'transfer' && $transaction->transfer_group_id) {
                $user->transactions()
                    ->where('transfer_group_id', $transaction->transfer_group_id)
                    ->get()
                    ->each
                    ->delete();
            } else {
                $transaction->delete();
            }
        });
    }
}
