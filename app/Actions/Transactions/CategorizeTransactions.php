<?php

namespace App\Actions\Transactions;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetAlerts;

/**
 * Moves many of the user's transactions into one category. Split
 * transactions are left alone: their categories live on the splits, and
 * so are refunds when the category isn't a spending one (a refund goes
 * back to the spending it came from).
 */
class CategorizeTransactions
{
    public function __construct(private BudgetAlerts $alerts) {}

    /**
     * @param  list<string>  $ids
     * @return array{updated: int, skipped: int}
     */
    public function handle(User $user, array $ids, string $categoryId): array
    {
        $refundsFit = Category::whereKey($categoryId)->value('type') === 'expense';

        $affected = $user->transactions()
            ->whereIn('id', $ids)
            ->whereDoesntHave('splits')
            // Neither income nor spending: there's no category for it.
            ->where('type', '!=', 'neutral')
            ->when(! $refundsFit, fn ($q) => $q->where('type', '!=', 'refund'))
            ->whereIn('type', Transaction::SPENDING_TYPES)
            ->get(['category_id', 'transaction_date']);

        $updated = $user->transactions()
            ->whereIn('id', $ids)
            ->whereDoesntHave('splits')
            // Neither income nor spending: there's no category for it.
            ->where('type', '!=', 'neutral')
            ->when(! $refundsFit, fn ($q) => $q->where('type', '!=', 'refund'))
            ->update(['category_id' => $categoryId]);

        // Old categories lose spend, the new one gains it.
        $this->alerts->checkMany($user, $affected->flatMap(fn ($t) => [
            [$t->category_id, $t->transaction_date],
            [$categoryId, $t->transaction_date],
        ]));

        return ['updated' => $updated, 'skipped' => count(array_unique($ids)) - $updated];
    }
}
