<?php

namespace App\Actions\Accounts;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Sets what an account held at the end of a day: its "opening" transaction.
 * The balance follows (TransactionObserver), so changing the opening
 * balance is the way to correct where an account starts.
 *
 * Signed: below zero is an overdraft or money owed on a card, stored as an
 * unsigned amount booked 'out'. Zero removes the opening balance.
 *
 * The web account page and PUT /api/v1/accounts/{id}/opening-balance both
 * use this; the generic transaction edit refuses opening balances, as its
 * income/expense form would turn them into one.
 */
class SetOpeningBalance
{
    public function handle(Account $account, float $amount, string $date): ?Transaction
    {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($account, $amount, $date) {
            // A statement import moves the opening balance under the same lock.
            Account::whereKey($account->id)->lockForUpdate()->first();
            $opening = $account->openingTransaction();

            if ($amount == 0.0) {
                $opening?->delete();

                return null;
            }

            $fields = [
                'amount' => abs($amount),
                'transfer_direction' => $amount < 0 ? 'out' : null,
                'transaction_date' => $date,
            ];

            if ($opening) {
                $opening->update($fields);

                return $opening;
            }

            return $account->transactions()->create([
                ...$fields,
                'user_id' => $account->user_id,
                'type' => 'opening',
                'currency' => $account->currency,
                'description' => 'Opening balance',
            ]);
        });
    }
}
