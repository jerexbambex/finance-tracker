<?php

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

test('lists only the user\'s accounts', function () {
    Account::factory()->for($this->user)->create(['name' => 'Mine']);
    Account::factory()->create(['name' => 'Someone else\'s']);

    $this->getJson('/api/v1/accounts')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Mine')
        ->assertJsonPath('data.0.transactionsCount', 0);
});

test('an opening balance is booked as a transaction', function () {
    $response = $this->postJson('/api/v1/accounts', [
        'name' => 'GTBank',
        'type' => 'savings',
        'currency' => 'NGN',
        'openingBalance' => 2500.5,
    ])->assertCreated();

    expect($response->json('data.balance'))->toEqual(2500.5);

    $account = Account::find($response->json('data.id'));
    expect($account->user_id)->toBe($this->user->id)
        ->and($account->transactions()->sole()->type)->toBe('opening');
});

test('unsupported currencies and types are refused', function () {
    $this->postJson('/api/v1/accounts', ['name' => 'X', 'type' => 'crypto', 'currency' => 'XYZ'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['type', 'currency']);
});

test('show includes this month\'s money in and out', function () {
    $account = Account::factory()->for($this->user)->create();
    Transaction::factory()->for($this->user)->for($account)->income()->create(['amount' => 300]);
    Transaction::factory()->for($this->user)->for($account)->expense()->create(['amount' => 120]);

    $this->getJson("/api/v1/accounts/{$account->id}")
        ->assertOk()
        ->assertJsonPath('data.balance', 180)
        ->assertJsonPath('data.thisMonth.in', 300)
        ->assertJsonPath('data.thisMonth.out', 120);
});

test('updating can\'t change the balance', function () {
    $account = Account::factory()->for($this->user)->create(['balance' => 50]);

    $this->patchJson("/api/v1/accounts/{$account->id}", ['name' => 'Renamed', 'balance' => 9999, 'isActive' => false])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed')
        ->assertJsonPath('data.isActive', false)
        ->assertJsonPath('data.balance', 50);
});

test('another user\'s account is not found', function () {
    $other = Account::factory()->create();

    $this->getJson("/api/v1/accounts/{$other->id}")->assertNotFound();
    $this->patchJson("/api/v1/accounts/{$other->id}", ['name' => 'Mine now'])->assertNotFound();
    $this->deleteJson("/api/v1/accounts/{$other->id}")->assertNotFound();

    expect($other->fresh())->not->toBeNull();
});

test('deleting removes the account', function () {
    $account = Account::factory()->for($this->user)->create();

    $this->deleteJson("/api/v1/accounts/{$account->id}")->assertOk();

    expect(Account::find($account->id))->toBeNull();
});
