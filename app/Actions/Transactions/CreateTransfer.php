<?php

namespace App\Actions\Transactions;

use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Moves money between two of the user's accounts as a pair of transfer
 * rows sharing a group id: an "out" leg on the source and an "in" leg on
 * the destination. TransactionObserver applies both balance changes.
 */
class CreateTransfer
{
    /**
     * @param  string  $errorKey  The field a currency mismatch is reported against.
     * @return string The transfer group id.
     */
    public function handle(
        User $user,
        Account $from,
        Account $to,
        float|int|string $amount,
        mixed $date,
        ?string $description = null,
        string $errorKey = 'to_account_id',
    ): string {
        abort_unless($from->user_id === $user->id && $to->user_id === $user->id, 403);

        // Cross-currency transfers need an FX rate, which isn't modelled yet; moving
        // equal nominal amounts between currencies would corrupt both balances.
        if ($from->currency !== $to->currency) {
            throw ValidationException::withMessages([
                $errorKey => "Both accounts must use the same currency ({$from->currency} → {$to->currency} is not supported).",
            ]);
        }

        $groupId = (string) Str::uuid();

        DB::transaction(function () use ($user, $from, $to, $amount, $date, $description, $groupId) {
            foreach ([[$from, 'out', "Transfer to {$to->name}"], [$to, 'in', "Transfer from {$from->name}"]] as [$account, $direction, $fallback]) {
                $user->transactions()->create([
                    'account_id' => $account->id,
                    'type' => 'transfer',
                    'transfer_group_id' => $groupId,
                    'transfer_direction' => $direction,
                    'amount' => $amount,
                    'currency' => $account->currency,
                    'description' => $description ?? $fallback,
                    'transaction_date' => $date,
                ]);
            }
        });

        return $groupId;
    }
}
