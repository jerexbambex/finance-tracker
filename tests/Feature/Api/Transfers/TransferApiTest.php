<?php

use App\Models\Account;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->current = Account::factory()->for($this->user)->create(['name' => 'Current', 'currency' => 'NGN', 'balance' => 0]);
    $this->savings = Account::factory()->for($this->user)->create(['name' => 'Savings', 'currency' => 'NGN', 'balance' => 0]);
    Sanctum::actingAs($this->user);
});

test('a transfer moves the money and answers with both legs', function () {
    $this->postJson('/api/v1/transfers', ['fromAccountId' => $this->current->id, 'toAccountId' => $this->savings->id, 'amount' => 400, 'date' => '2026-12-01'])
        ->assertCreated()
        ->assertJsonPath('data.legs.0.transferDirection', 'out')
        ->assertJsonPath('data.legs.0.description', 'Transfer to Savings')
        ->assertJsonPath('data.legs.1.transferDirection', 'in')
        ->assertJsonPath('data.legs.1.accountId', $this->savings->id);

    expect($this->current->fresh()->balance)->toEqual(-400)
        ->and($this->savings->fresh()->balance)->toEqual(400);
});

test('accounts in different currencies can\'t transfer', function () {
    $dollars = Account::factory()->for($this->user)->create(['currency' => 'USD']);

    $this->postJson('/api/v1/transfers', ['fromAccountId' => $this->current->id, 'toAccountId' => $dollars->id, 'amount' => 1, 'date' => '2026-12-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('toAccountId');
});

test('both accounts must be the user\'s and different', function () {
    $theirs = Account::factory()->create(['currency' => 'NGN']);

    $this->postJson('/api/v1/transfers', ['fromAccountId' => $this->current->id, 'toAccountId' => $theirs->id, 'amount' => 1, 'date' => '2026-12-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('toAccountId');

    $this->postJson('/api/v1/transfers', ['fromAccountId' => $this->current->id, 'toAccountId' => $this->current->id, 'amount' => 1, 'date' => '2026-12-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fromAccountId');

    expect($this->current->fresh()->balance)->toEqual(0);
});
