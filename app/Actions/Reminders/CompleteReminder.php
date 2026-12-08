<?php

namespace App\Actions\Reminders;

use App\Models\Reminder;
use Illuminate\Support\Facades\DB;

/**
 * Marks a reminder done. A recurring one gets its next occurrence, on the
 * anchor day clamped to the month's length: a reminder on the 31st goes
 * Jan 31, Feb 28, Mar 31.
 */
class CompleteReminder
{
    /** @return Reminder|null The next occurrence, for a recurring reminder. */
    public function handle(Reminder $reminder): ?Reminder
    {
        if ($reminder->is_completed) {
            return null;
        }

        return DB::transaction(function () use ($reminder) {
            $reminder->update(['is_completed' => true, 'completed_at' => now()]);

            if (! $reminder->is_recurring || ! $reminder->frequency) {
                return null;
            }

            return $reminder->user->reminders()->create([
                'title' => $reminder->title,
                'description' => $reminder->description,
                'category_id' => $reminder->category_id,
                'amount' => $reminder->amount,
                'due_date' => $reminder->nextDueDate(),
                'anchor_day' => $reminder->anchor_day ?? $reminder->due_date->day,
                'is_recurring' => true,
                'frequency' => $reminder->frequency,
            ]);
        });
    }
}
