<?php

use App\Models\Category;
use App\Models\Reminder;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-08 12:00:00');
    $this->user = User::factory()->create(['timezone' => 'Africa/Lagos']);
    Sanctum::actingAs($this->user);
});

function apiReminder(User $user, array $attributes = []): Reminder
{
    return $user->reminders()->create(['title' => 'Rent', 'due_date' => '2026-12-31', 'is_recurring' => false, ...$attributes]);
}

test('a reminder is created, shown, updated and deleted', function () {
    $bills = Category::factory()->for($this->user)->create(['name' => 'Bills']);

    $id = $this->postJson('/api/v1/reminders', [
        'title' => 'DSTV', 'amount' => 24500.5, 'dueDate' => '2026-12-10', 'categoryId' => $bills->id,
        'isRecurring' => true, 'frequency' => 'monthly',
    ])->assertCreated()
        ->assertJsonPath('data.amount', 24500.5)
        ->assertJsonPath('data.status', 'soon')
        ->assertJsonPath('data.category.name', 'Bills')
        ->json('data.id');

    $this->getJson("/api/v1/reminders/{$id}")->assertOk()->assertJsonPath('data.frequency', 'monthly');

    $this->putJson("/api/v1/reminders/{$id}", ['title' => 'DSTV Premium', 'dueDate' => '2026-12-08'])
        ->assertOk()
        ->assertJsonPath('data.title', 'DSTV Premium')
        ->assertJsonPath('data.status', 'today')
        ->assertJsonPath('data.isRecurring', false)
        ->assertJsonPath('data.frequency', null);

    $this->deleteJson("/api/v1/reminders/{$id}")->assertOk();
    expect(Reminder::count())->toBe(0);
});

test('a recurring reminder needs a frequency', function () {
    $this->postJson('/api/v1/reminders', ['title' => 'Rent', 'dueDate' => '2026-12-31', 'isRecurring' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('frequency');
});

test('the list says which reminders are overdue, due today or soon, and can be filtered', function () {
    apiReminder($this->user, ['title' => 'Late', 'due_date' => '2026-12-01']);
    apiReminder($this->user, ['title' => 'Paid', 'due_date' => '2026-12-02', 'is_completed' => true]);
    apiReminder($this->user, ['title' => 'Later', 'due_date' => '2027-02-01']);
    apiReminder(User::factory()->create(), ['title' => 'Not mine']);

    $this->getJson('/api/v1/reminders')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.status', 'overdue')
        ->assertJsonPath('data.1.status', 'completed')
        ->assertJsonPath('data.2.status', 'upcoming');

    $this->getJson('/api/v1/reminders?completed=0')->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/reminders?status=overdue')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Late');
});

test('completing a recurring reminder creates the next one, once', function () {
    $reminder = apiReminder($this->user, ['due_date' => '2027-01-31', 'is_recurring' => true, 'frequency' => 'monthly', 'amount' => 150000]);

    $this->postJson("/api/v1/reminders/{$reminder->id}/complete")
        ->assertOk()
        ->assertJsonPath('data.reminder.isCompleted', true)
        ->assertJsonPath('data.next.dueDate', '2027-02-28')
        ->assertJsonPath('data.next.amount', 150000);

    $this->postJson("/api/v1/reminders/{$reminder->id}/complete")->assertOk()->assertJsonPath('data.next', null);
    expect($this->user->reminders()->count())->toBe(2);
});

test('another user\'s reminder is not found', function () {
    $theirs = apiReminder(User::factory()->create());

    $this->getJson("/api/v1/reminders/{$theirs->id}")->assertNotFound();
    $this->postJson("/api/v1/reminders/{$theirs->id}/complete")->assertNotFound();
    $this->deleteJson("/api/v1/reminders/{$theirs->id}")->assertNotFound();
});
