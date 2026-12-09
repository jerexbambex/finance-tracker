<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Statements\ImportCategorizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Before refunds existed, money back on a purchase was booked as income: an
 * import read "refund" as income, and the forms had nothing else. This finds
 * income whose description reads as a refund and, with --apply, re-files it as
 * a refund. The balance doesn't move (both are money in); income goes down and
 * spending in the matching category goes down by the same amount.
 *
 * An income category is never kept on a refund: the row gets the spending
 * category the user's history or the keyword rules suggest, or none.
 */
class ReclassifyRefunds extends Command
{
    protected $signature = 'transactions:reclassify-refunds
        {--user= : Only this user (id or email)}
        {--apply : Write the changes; without it, only lists what would change}';

    protected $description = 'Re-file income that reads as a refund as a refund';

    public function handle(ImportCategorizer $categorizer): int
    {
        $query = Transaction::query()
            ->where('type', 'income')
            ->whereNull('transfer_group_id')
            // A refund is never split; split income is left for the user to sort out.
            ->whereDoesntHave('splits')
            // Narrowed in SQL first; looksLikeRefund() makes the call on each.
            ->where(fn ($q) => $q->where('description', 'like', '%refund%')
                ->orWhere('description', 'like', '%revers%')
                ->orWhere('description', 'like', '%rvsl%')
                ->orWhere('description', 'like', '%charge%back%'))
            ->with(['user', 'category'])
            ->orderBy('transaction_date');

        if ($only = $this->option('user')) {
            $user = User::where('id', $only)->orWhere('email', $only)->first();
            if (! $user) {
                $this->error('No such user.');

                return self::FAILURE;
            }
            $query->where('user_id', $user->id);
        }

        $plan = collect();
        foreach ($query->lazy(500) as $t) {
            if (! Transaction::looksLikeRefund((string) $t->description)) {
                continue;
            }
            $categoryId = $t->category?->type === 'expense'
                ? $t->category_id
                : ($categorizer->suggest($t->user, (string) $t->description, 'refund')['category_id'] ?? null);
            $plan->push([$t, $categoryId]);
        }

        if ($plan->isEmpty()) {
            $this->info('No income reads as a refund.');

            return self::SUCCESS;
        }

        $names = Category::whereIn('id', $plan->pluck(1)->filter())->pluck('name', 'id');
        $this->table(
            ['Date', 'Description', 'Amount', 'Currency', 'Category now', 'As a refund'],
            $plan->map(fn ($p) => [
                $p[0]->transaction_date->toDateString(),
                mb_strimwidth((string) $p[0]->description, 0, 50, '…'),
                number_format($p[0]->amount, 2),
                $p[0]->currency,
                $p[0]->category?->name ?? '—',
                $names[$p[1]] ?? 'Uncategorized',
            ])->all(),
        );

        if (! $this->option('apply')) {
            $this->info("{$plan->count()} would change. Run again with --apply to write them.");

            return self::SUCCESS;
        }

        // One by one so TransactionObserver sees each (income to refund nets to zero on the balance).
        DB::transaction(fn () => $plan->each(fn ($p) => $p[0]->update(['type' => 'refund', 'category_id' => $p[1]])));

        $this->info("Re-filed {$plan->count()} as refunds.");

        return self::SUCCESS;
    }
}
