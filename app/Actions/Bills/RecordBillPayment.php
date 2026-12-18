<?php

namespace App\Actions\Bills;

use App\Actions\Reminders\CompleteReminder;
use App\Exceptions\BillAlreadyPaid;
use App\Models\RecurringTransaction;
use App\Models\Reminder;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a transaction as a bill's payment, so the bill is never recorded
 * again for the same due date:
 * - a reminder is marked done (a recurring one gets its next due date);
 * - a recurring schedule's next due date is the one paid, and the schedule
 *   moves on, so the daily job won't record it as well.
 *
 * A due date that already has its payment is refused with BillAlreadyPaid,
 * which names it. Recording the same payment again changes nothing, so a
 * retried request is safe. The caller has checked that the transaction and
 * the bill are the user's.
 */
class RecordBillPayment
{
    public function __construct(private CompleteReminder $completer) {}

    /** @param  array<string, string>  $errorKeys  How the caller names reminder_id and recurring_transaction_id. */
    public function handle(Transaction $transaction, Reminder|RecurringTransaction $bill, array $errorKeys = []): void
    {
        $field = $bill instanceof Reminder ? 'reminder_id' : 'recurring_transaction_id';
        $fail = fn (string $message) => throw ValidationException::withMessages([$errorKeys[$field] ?? $field => $message]);

        if ($transaction->{$field} === $bill->id) {
            return;
        }
        if ($transaction->reminder_id !== null || $transaction->recurring_transaction_id !== null) {
            $fail('This transaction is already recorded as another bill\'s payment.');
        }

        DB::transaction(function () use ($transaction, $bill, $fail) {
            // Locked, so two requests (or a request and the daily job) can't
            // both take the same due date; the unique indexes back this up.
            if ($bill instanceof Reminder) {
                $this->payReminder($transaction, Reminder::whereKey($bill->id)->lockForUpdate()->firstOrFail(), $fail);
            } else {
                $this->paySchedule($transaction, RecurringTransaction::whereKey($bill->id)->lockForUpdate()->firstOrFail(), $fail);
            }
        });
    }

    private function payReminder(Transaction $transaction, Reminder $reminder, \Closure $fail): void
    {
        if ($transaction->type !== 'expense') {
            $fail('A bill is paid with an expense.');
        }
        if ($paid = Transaction::where('reminder_id', $reminder->id)->first()) {
            throw new BillAlreadyPaid($paid);
        }

        $transaction->forceFill(['reminder_id' => $reminder->id, 'bill_due_date' => $reminder->due_date])->save();
        // Done already (marked paid without recording it): it just gets its payment.
        $this->completer->handle($reminder);
    }

    private function paySchedule(Transaction $transaction, RecurringTransaction $schedule, \Closure $fail): void
    {
        if ($transaction->type !== $schedule->type) {
            $fail($schedule->type === 'income' ? 'This schedule records income.' : 'This schedule records spending.');
        }

        $due = $schedule->next_due_date->copy()->startOfDay();
        // Its last due date was recorded already and the schedule moved on:
        // taking the next one now would leave that one never recorded.
        if ($transaction->transaction_date->lt($due->copy()->subDays($schedule->earlyDays()))) {
            $fail("{$schedule->description} isn't due until {$due->format('j M Y')}. Its earlier payment is already recorded.");
        }
        if ($paid = Transaction::where('recurring_transaction_id', $schedule->id)->whereDate('bill_due_date', $due)->first()) {
            throw new BillAlreadyPaid($paid);
        }

        $transaction->forceFill(['recurring_transaction_id' => $schedule->id, 'bill_due_date' => $due])->save();
        $schedule->advanceSchedule();
        $schedule->save();
    }
}
