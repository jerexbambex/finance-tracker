<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetAlerts;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a transaction. A transfer is one operation, so deleting either leg
 * deletes both and both balances reverse. Rows are deleted one by one so
 * TransactionObserver sees each.
 */
class DeleteTransaction
{
    public function __construct(private BudgetAlerts $alerts) {}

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

        // Removing a refund puts its spending back, which can tip a budget over.
        if ($transaction->type === 'refund') {
            $this->alerts->checkMany($user, [[$transaction->category_id, $transaction->transaction_date]]);
        }
    }
}
