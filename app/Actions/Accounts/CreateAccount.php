<?php

namespace App\Actions\Accounts;

use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Opens an account. Its balance starts at zero and any opening balance is
 * booked as an "opening" transaction, so the balance always rebuilds from
 * the ledger (TransactionObserver keeps it in step).
 */
class CreateAccount
{
    /**
     * @param  array{name: string, type: string, balance: float|int|string, currency: string, description?: ?string}  $data
     */
    public function handle(User $user, array $data): Account
    {
        $openingBalance = (float) $data['balance'];

        return DB::transaction(function () use ($user, $data, $openingBalance) {
            $account = $user->accounts()->create([...$data, 'balance' => 0]);

            if ($openingBalance > 0) {
                $account->transactions()->create([
                    'user_id' => $user->id,
                    'type' => 'opening',
                    'amount' => $openingBalance,
                    'currency' => $account->currency,
                    'description' => 'Opening balance',
                    'transaction_date' => now(),
                ]);
            }

            return $account->refresh();
        });
    }
}
