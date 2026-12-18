<?php

namespace App\Console\Commands;

use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Services\BudgetAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessRecurringTransactions extends Command
{
    protected $signature = 'transactions:process-recurring';

    protected $description = 'Process due recurring transactions and create actual transactions';

    public function handle(BudgetAlerts $alerts)
    {
        $dueTransactions = RecurringTransaction::where('is_active', true)
            ->whereDate('next_due_date', '<=', now())
            ->with(['account', 'user'])
            ->get();

        $processed = 0;

        foreach ($dueTransactions as $recurring) {
            // Atomic: created transaction (+ observer balance update) and the
            // next_due_date advance commit together, so a mid-loop failure can't
            // create the transaction without advancing the schedule (or vice versa).
            $created = DB::transaction(function () use ($recurring) {
                // Read again under a lock: a payment recorded by its owner (which
                // moves the schedule on), or another run, may have got here first.
                $recurring = RecurringTransaction::whereKey($recurring->id)->lockForUpdate()->with('account')->first();
                if ($recurring === null || ! $recurring->is_active || $recurring->next_due_date->gt(now())) {
                    return null;
                }

                $due = $recurring->next_due_date->copy()->startOfDay();
                // Each due date is recorded once: one its owner already recorded
                // as this bill's payment just moves the schedule on.
                $paid = $recurring->payments()->whereDate('bill_due_date', $due)->exists();
                $transaction = $paid ? null : Transaction::create([
                    'user_id' => $recurring->user_id,
                    'account_id' => $recurring->account_id,
                    'category_id' => $recurring->category_id,
                    'type' => $recurring->type,
                    'amount' => $recurring->amount,
                    'currency' => $recurring->account->currency,
                    'description' => $recurring->description.' (Auto)',
                    'transaction_date' => now(),
                    'is_recurring' => true,
                    'recurring_transaction_id' => $recurring->id,
                    'bill_due_date' => $due,
                ]);

                $recurring->advanceSchedule();
                $recurring->save();

                return $transaction;
            });

            if ($created?->type === 'expense' && $recurring->user) {
                // Outside the DB transaction: a mail failure mustn't undo the payment.
                $alerts->checkCategory($recurring->user, $recurring->category_id, now());
            }

            $processed += $created ? 1 : 0;
        }

        $this->info("Processed {$processed} recurring transactions.");

        return 0;
    }
}
