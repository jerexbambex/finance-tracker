<?php

namespace App\Actions\Income;

use App\Models\Transaction;
use App\Models\User;
use App\Services\Income\MoneyInReview;
use App\Services\Income\MoneyInSender;
use App\Services\Statements\ImportCategorizer;
use Illuminate\Support\Facades\DB;

/**
 * Says what recorded money in is: income, or why it isn't. Works on what an
 * import left unconfirmed, and on money already counted as income, so an
 * older import can be put right. The account's balance doesn't change.
 */
class ConfirmMoneyIn
{
    public function __construct(private MoneyInReview $review, private ImportCategorizer $categorizer) {}

    /**
     * @param  array<string, string>  $answers  transaction id => answer (IncomeAnswer::ANSWERS)
     * @return array{updated: int, skipped: int} Skipped: not the user's, or not money in that could be income.
     */
    public function handle(User $user, array $answers): array
    {
        // Saved ids are lowercase. MySQL finds a row by its id in either case,
        // but an array key has to match exactly.
        $answers = array_change_key_case($answers);

        $updated = DB::transaction(function () use ($user, $answers) {
            $transactions = $user->transactions()
                ->whereIn('id', array_keys($answers))
                ->where(fn ($q) => $q->where('type', 'income')
                    ->orWhere(fn ($q) => $q->where('type', 'neutral')->where('transfer_direction', 'in')))
                // A schedule's payment (a recurring salary) is what the schedule says it is.
                ->whereNull('recurring_transaction_id')
                ->lockForUpdate()
                ->get();

            $senders = [];
            foreach ($transactions as $transaction) {
                $answer = $answers[$transaction->id];
                if ($sender = MoneyInSender::key((string) $transaction->description)) {
                    $senders[$sender] = $answer;
                }
                if ($answer === 'income') {
                    if ($transaction->type !== 'income') {
                        $transaction->update([
                            'type' => 'income',
                            'transfer_direction' => null,
                            'neutral_kind' => null,
                            'category_id' => $this->categorizer->suggest($user, (string) $transaction->description, 'income')['category_id'] ?? null,
                        ]);
                    }

                    continue;
                }
                $transaction->splits()->delete();
                $transaction->update(['type' => 'neutral', 'transfer_direction' => 'in', 'neutral_kind' => $answer, 'category_id' => null]);
            }
            $this->review->remember($user, $senders);

            return $transactions->count();
        });

        return ['updated' => $updated, 'skipped' => count($answers) - $updated];
    }
}
