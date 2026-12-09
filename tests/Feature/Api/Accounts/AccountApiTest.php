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

test('an account can open overdrawn', function () {
    $id = $this->postJson('/api/v1/accounts', ['name' => 'Visa', 'type' => 'credit_card', 'currency' => 'CAD', 'openingBalance' => -420.75])
        ->assertCreated()
        ->assertJsonPath('data.balance', -420.75)
        ->json('data.id');

    $this->getJson("/api/v1/accounts/{$id}")
        ->assertJsonPath('data.openingBalance', ['amount' => -420.75, 'date' => now()->toDateString()]);
});

test('the opening balance is set, changed, made negative and removed', function () {
    $account = Account::factory()->for($this->user)->create(['currency' => 'CAD']);
    Transaction::factory()->for($this->user)->for($account)->create(['type' => 'expense', 'amount' => 25, 'transaction_date' => '2026-11-03']);
    $set = fn (float $amount, string $date = '2026-10-31') => $this->putJson("/api/v1/accounts/{$account->id}/opening-balance", ['amount' => $amount, 'date' => $date]);

    $set(998.43)->assertOk()
        ->assertJsonPath('data.balance', 973.43)
        ->assertJsonPath('data.openingBalance', ['amount' => 998.43, 'date' => '2026-10-31']);

    $set(-100, '2026-10-01')->assertOk()
        ->assertJsonPath('data.balance', -125)
        ->assertJsonPath('data.openingBalance', ['amount' => -100, 'date' => '2026-10-01']);
    expect($account->transactions()->where('type', 'opening')->count())->toBe(1);

    $set(0)->assertOk()
        ->assertJsonPath('data.balance', -25)
        ->assertJsonPath('data.openingBalance', null);
});

test('the opening balance is checked and kept to the user\'s accounts', function () {
    $account = Account::factory()->for($this->user)->create();

    $this->putJson("/api/v1/accounts/{$account->id}/opening-balance", ['amount' => 'lots', 'date' => '31/10/2026'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount', 'date']);

    $this->putJson('/api/v1/accounts/'.Account::factory()->create()->id.'/opening-balance', ['amount' => 5, 'date' => '2026-10-31'])
        ->assertNotFound();
});

test('the opening balance can\'t come after the first transaction, or have more than cents', function () {
    $account = Account::factory()->for($this->user)->create();
    Transaction::factory()->for($this->user)->for($account)->create(['type' => 'expense', 'amount' => 40, 'transaction_date' => '2026-11-01']);
    $set = fn (array $body) => $this->putJson("/api/v1/accounts/{$account->id}/opening-balance", $body);

    $set(['amount' => 500, 'date' => '2026-12-01'])->assertUnprocessable()->assertJsonValidationErrors('date');
    $set(['amount' => 0.004, 'date' => '2026-10-31'])->assertUnprocessable()->assertJsonValidationErrors('amount');
    $set(['amount' => 500, 'date' => '1800-01-01'])->assertUnprocessable()->assertJsonValidationErrors('date');
    $set(['amount' => 500, 'date' => '2026-11-01'])->assertOk()->assertJsonPath('data.balance', 460);
    $this->postJson('/api/v1/accounts', ['name' => 'X', 'type' => 'cash', 'currency' => 'CAD', 'openingBalance' => 1.234])
        ->assertUnprocessable()->assertJsonValidationErrors('openingBalance');
});
