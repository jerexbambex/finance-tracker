<?php

use App\Models\PageVisit;
use App\Models\RefreshToken;
use App\Models\StatementExtraction;
use App\Models\StatusCheck;
use App\Services\Statements\StatementUploads;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Laravel\Converse\Models\Thread;
use Laravel\Converse\Models\ThreadEvent;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('transactions:process-recurring')->daily()->withoutOverlapping();

// Carry budgets into the new period. Runs daily (not only on the 1st) so a
// missed night still recovers; the rolled_over_at stamp keeps it idempotent.
Schedule::command('budgets:rollover')->dailyAt('00:10')->withoutOverlapping();

// Refresh FX rates, then record today's net worth. Order doesn't matter for
// the snapshot itself (raw per-currency balances are stored, converted at
// read time), but keeping rates fresh first means anyone looking right after
// midnight sees today's rate, not yesterday's.
Schedule::command('exchangerates:update')->dailyAt('00:05')->withoutOverlapping();
Schedule::command('networth:snapshot')->dailyAt('00:15')->withoutOverlapping();
Schedule::command('reminders:send')->dailyAt('09:00');

// Uptime history for the public status page.
Schedule::command('status:record')->everyFiveMinutes()->withoutOverlapping();

// Keep ~90 days of history; drop anything older.
Schedule::call(function () {
    StatusCheck::where('checked_at', '<', now()->subDays(95))->delete();
})->daily();

// Same retention for the page-visit log the admin visitors widgets read —
// it's an event log (one row per page view), not a value worth keeping
// indefinitely.
Schedule::call(function () {
    PageVisit::where('visited_at', '<', now()->subDays(90))->delete();
})->daily();

// Transactions read from PDF statements are kept only long enough to make
// re-uploads free (StatementExtraction::RETENTION_DAYS).
Schedule::command('model:prune', ['--model' => [StatementExtraction::class]])->dailyAt('03:00');
// Assistant chats with no activity for CONVERSE_STORAGE_RETENTION days (default 60).
Schedule::command('model:prune', ['--model' => [ThreadEvent::class, Thread::class]])->dailyAt('03:15');

// Mobile API sign-ins: expired access tokens, and refresh tokens a week past expiry.
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->dailyAt('03:30');
Schedule::command('model:prune', ['--model' => [RefreshToken::class]])->dailyAt('03:35');
// Statements uploaded through the mobile API are kept a day for preview and import.
Schedule::call(fn () => app(StatementUploads::class)->prune())->hourly()->name('prune-statement-uploads');
