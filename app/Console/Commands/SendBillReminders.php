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
        // Reminders due today through 3 days ahead, where "today" is each
        // owner's own calendar day. Every timezone's date is within a day of
        // UTC's, so fetch one day either side and narrow per user. due_date is
        // a DATE: compare whole days, with an exclusive upper bound so it also
        // holds where dates carry a time.
        $reminders = Reminder::with('user')
            ->where('is_completed', false)
            ->where('due_date', '>=', today()->subDay()->toDateString())
            ->where('due_date', '<', today()->addDays(5)->toDateString())
            ->get()
            ->filter(function (Reminder $reminder) {
                $today = $reminder->user->localToday();
                $due = $reminder->due_date->copy()->startOfDay();

                return $due->gte($today) && $due->lt($today->copy()->addDays(4));
            });

        $sent = 0;

        foreach ($reminders as $reminder) {
            $reminder->user->notify(new BillReminderNotification($reminder));
            $sent++;
        }

        $this->info("Sent {$sent} bill reminder notifications.");

        return Command::SUCCESS;
    }
}
