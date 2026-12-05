<?php

use App\Models\User;
use App\Notifications\BillReminderNotification;
use Illuminate\Support\Facades\Notification;

// Due dates are judged against the owner's calendar day. At 03:00 UTC on
// Dec 5 it is still the evening of Dec 4 in Los Angeles.

beforeEach(fn () => $this->travelTo('2026-12-05 03:00:00'));

function remind(User $user, string $title, string $date): void
{
    $user->reminders()->create(['title' => $title, 'due_date' => $date, 'is_recurring' => false]);
}

test('the browser timezone cookie is saved on the user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withUnencryptedCookie('tz', 'Africa/Lagos')->get(route('reminders.index'))->assertOk();
    expect($user->fresh()->timezone)->toBe('Africa/Lagos');

    $this->actingAs($user)->withUnencryptedCookie('tz', 'Not/AZone')->get(route('reminders.index'))->assertOk();
    expect($user->fresh()->timezone)->toBe('Africa/Lagos');
});

test('local today follows the user timezone', function () {
    expect(User::factory()->make(['timezone' => 'America/Los_Angeles'])->localToday()->toDateString())->toBe('2026-12-04')
        ->and(User::factory()->make(['timezone' => 'Africa/Lagos'])->localToday()->toDateString())->toBe('2026-12-05')
        ->and(User::factory()->make(['timezone' => null])->localToday()->toDateString())->toBe('2026-12-05');
});

test('reminders are grouped by the owner\'s day', function () {
    $user = User::factory()->create(['timezone' => 'America/Los_Angeles']);
    remind($user, 'Phone', '2026-12-04');

    $this->actingAs($user)->get(route('reminders.index'))
        ->assertInertia(fn ($page) => $page
            ->where('reminders.today.0.title', 'Phone')
            ->missing('reminders.overdue'));
});

test('bill emails use each owner\'s day', function () {
    Notification::fake();
    $la = User::factory()->create(['timezone' => 'America/Los_Angeles']);
    $utc = User::factory()->create();
    foreach ([$la, $utc] as $user) {
        remind($user, 'Dec 4', '2026-12-04');
        remind($user, 'Dec 7', '2026-12-07');
        remind($user, 'Dec 8', '2026-12-08');
    }

    $this->artisan('reminders:send')->assertSuccessful();

    $titles = fn (User $user) => collect(Notification::sent($user, BillReminderNotification::class))
        ->map(fn ($n) => $n->reminder->title)->sort()->values()->all();

    expect($titles($la))->toBe(['Dec 4', 'Dec 7'])
        ->and($titles($utc))->toBe(['Dec 7', 'Dec 8']);
});
