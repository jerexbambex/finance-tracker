<?php

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Support\Recurrence;
use Illuminate\Support\Carbon;

// Month-based schedules land on their anchor day, clamped to the month's
// length. Plain addMonth() overflowed: Jan 31 + 1 month = Mar 3, skipping
// February and leaving the schedule on the 3rd from then on.

function walk(string $start, string $frequency, int $steps, ?int $anchor = null): array
{
    $date = Carbon::parse($start);
    $dates = [];
    for ($i = 0; $i < $steps; $i++) {
        $date = Recurrence::next($date, $frequency, $anchor);
        $dates[] = $date->toDateString();
    }

    return $dates;
}

test('monthly schedules on the 31st clamp to short months and come back', function () {
    expect(walk('2027-01-31', 'monthly', 4, 31))
        ->toBe(['2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31']);
});

test('the anchor defaults to the starting day', function () {
    expect(walk('2027-01-30', 'monthly', 2))->toBe(['2027-02-28', '2027-03-28'])
        ->and(walk('2027-01-30', 'monthly', 2, 30))->toBe(['2027-02-28', '2027-03-30']);
});

test('quarterly and yearly schedules clamp too', function () {
    expect(walk('2026-11-30', 'quarterly', 2, 30))->toBe(['2027-02-28', '2027-05-30'])
        ->and(walk('2028-02-29', 'yearly', 4, 29))->toBe(['2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']);
});

test('day and week based schedules are unchanged', function () {
    expect(walk('2027-01-31', 'daily', 1))->toBe(['2027-02-01'])
        ->and(walk('2027-01-31', 'weekly', 1))->toBe(['2027-02-07'])
        ->and(walk('2027-01-31', 'biweekly', 1))->toBe(['2027-02-14']);
});

function rentOnThe31st(): RecurringTransaction
{
    $user = User::factory()->create();
    $account = Account::create(['user_id' => $user->id, 'name' => 'Main', 'type' => 'checking', 'balance' => 0, 'currency' => 'USD', 'is_active' => true]);

    return RecurringTransaction::create([
        'user_id' => $user->id,
        'account_id' => $account->id,
        'type' => 'expense',
        'amount' => 1200,
        'description' => 'Rent',
        'frequency' => 'monthly',
        'next_due_date' => '2027-01-31',
        'is_active' => true,
    ]);
}

test('processing keeps a monthly schedule on the 31st', function () {
    $rent = rentOnThe31st();
    expect($rent->anchor_day)->toBe(31);

    foreach (['2027-01-31' => '2027-02-28', '2027-02-28' => '2027-03-31', '2027-03-31' => '2027-04-30'] as $today => $next) {
        $this->travelTo("{$today} 08:00:00");
        $this->artisan('transactions:process-recurring')->assertSuccessful();
        expect($rent->fresh()->next_due_date->toDateString())->toBe($next)
            ->and($rent->fresh()->anchor_day)->toBe(31);
    }
});

test('setting a new due date re-anchors the schedule', function () {
    $rent = rentOnThe31st();

    $rent->update(['next_due_date' => '2027-03-15']);

    expect($rent->fresh()->anchor_day)->toBe(15);
});

test('projections follow the anchor day', function () {
    $rent = rentOnThe31st();

    $dates = array_map(
        fn ($date) => $date->toDateString(),
        $rent->occurrencesBetween(Carbon::parse('2027-01-01'), Carbon::parse('2027-04-30')),
    );

    expect($dates)->toBe(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30']);
});

function completeNext(User $user): string
{
    $open = $user->reminders()->where('is_completed', false)->sole();
    test()->actingAs($user)->post(route('reminders.complete', $open))->assertRedirect();

    return $user->reminders()->where('is_completed', false)->sole()->due_date->toDateString();
}

test('a monthly reminder on the 31st returns to the 31st after February', function () {
    $user = User::factory()->create();
    $user->reminders()->create([
        'title' => 'Card bill',
        'due_date' => '2027-01-31',
        'is_recurring' => true,
        'frequency' => 'monthly',
    ]);

    expect([completeNext($user), completeNext($user), completeNext($user)])
        ->toBe(['2027-02-28', '2027-03-31', '2027-04-30']);
});

test('a yearly reminder on Feb 29 comes back on leap years', function () {
    $user = User::factory()->create();
    $user->reminders()->create([
        'title' => 'Domain renewal',
        'due_date' => '2028-02-29',
        'is_recurring' => true,
        'frequency' => 'yearly',
    ]);

    $dates = [];
    for ($i = 0; $i < 4; $i++) {
        $dates[] = completeNext($user);
    }

    expect($dates)->toBe(['2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']);
});

test('editing a reminder\'s due date re-anchors it', function () {
    $user = User::factory()->create();
    $reminder = $user->reminders()->create([
        'title' => 'Card bill',
        'due_date' => '2027-01-31',
        'is_recurring' => true,
        'frequency' => 'monthly',
    ]);
    expect($reminder->anchor_day)->toBe(31);

    $reminder->update(['due_date' => '2027-02-15']);

    expect($reminder->fresh()->anchor_day)->toBe(15)
        ->and(completeNext($user))->toBe('2027-03-15');
});
