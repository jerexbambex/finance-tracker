<?php

namespace App\Console\Commands;

use App\Models\Reminder;
use App\Notifications\BillReminderNotification;
use Illuminate\Console\Command;

class SendBillReminders extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Send email notifications for upcoming bill reminders';

    public function handle()
    {
        // Reminders due today through 3 days ahead. due_date is a DATE, so compare
        // whole days: against now() a bill due today (midnight) would be skipped.
        // The upper bound is exclusive so it also holds where dates carry a time.
        $reminders = Reminder::with('user')
            ->where('is_completed', false)
            ->where('due_date', '>=', today()->toDateString())
            ->where('due_date', '<', today()->addDays(4)->toDateString())
            ->get();

        $sent = 0;

        foreach ($reminders as $reminder) {
            $reminder->user->notify(new BillReminderNotification($reminder));
            $sent++;
        }

        $this->info("Sent {$sent} bill reminder notifications.");

        return Command::SUCCESS;
    }
}
