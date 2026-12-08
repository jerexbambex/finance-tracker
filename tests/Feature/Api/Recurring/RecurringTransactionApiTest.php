<?php

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    Sanctum::actingAs($this->user);
});

function apiSchedule(array $overrides = []): array
{
    return [
        'accountId' => test()->account->id,
        'type' => 'expense',
        'amount' => 120,
        'description' => 'Netflix',
        'frequency' => 'monthly',
        'nextDueDate' => '2026-12-20',
        ...$overrides,
    ];
}

test('creates a schedule with its monthly cost', function () {
    $this->postJson('/api/v1/recurring-transactions', apiSchedule(['frequency' => 'yearly', 'amount' => 1200]))
        ->assertCreated()
        ->assertJsonPath('data.monthlyEquivalent', 100)
        ->assertJsonPath('data.account.id', $this->account->id)
        ->assertJsonPath('data.isActive', true);
});

test('updates, pauses and deletes a schedule', function () {
    $id = $this->postJson('/api/v1/recurring-transactions', apiSchedule())->json('data.id');

    $this->putJson("/api/v1/recurring-transactions/{$id}", apiSchedule(['amount' => 150, 'frequency' => 'weekly']))
        ->assertOk()
        ->assertJsonPath('data.amount', 150)
        ->assertJsonPath('data.frequency', 'weekly');

    $this->postJson("/api/v1/recurring-transactions/{$id}/toggle")->assertOk()->assertJsonPath('data.isActive', false);
    $this->postJson("/api/v1/recurring-transactions/{$id}/toggle")->assertOk()->assertJsonPath('data.isActive', true);

    $this->deleteJson("/api/v1/recurring-transactions/{$id}")->assertOk();
    expect(RecurringTransaction::find($id))->toBeNull();
});

test('the account must be the user\'s and the frequency known', function () {
    $this->postJson('/api/v1/recurring-transactions', apiSchedule(['accountId' => Account::factory()->create()->id, 'frequency' => 'hourly']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['accountId', 'frequency']);
});

test('another user\'s schedule is not found', function () {
    $other = User::factory()->create();
    $theirs = RecurringTransaction::create([
        'user_id' => $other->id, 'account_id' => Account::factory()->for($other)->create()->id, 'type' => 'expense',
        'amount' => 5, 'description' => 'X', 'frequency' => 'monthly', 'next_due_date' => '2026-12-01', 'is_active' => true,
    ]);

    $this->getJson("/api/v1/recurring-transactions/{$theirs->id}")->assertNotFound();
    $this->postJson("/api/v1/recurring-transactions/{$theirs->id}/toggle")->assertNotFound();
});
