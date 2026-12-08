<?php

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-08 12:00:00');
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    $this->account = Account::factory()->for($this->user)->create(['name' => 'GTBank', 'currency' => 'NGN']);
    Sanctum::actingAs($this->user);
});

test('net worth has a trend, the change over the range and each account', function () {
    Transaction::factory()->for($this->user)->for($this->account)->income()->create(['amount' => 100000, 'currency' => 'NGN', 'transaction_date' => '2026-11-01']);

    $this->getJson('/api/v1/net-worth?range=30')
        ->assertOk()
        ->assertJsonPath('data.range', 30)
        ->assertJsonPath('data.baseCurrency', 'NGN')
        ->assertJsonPath('data.currentTotal', 100000)
        ->assertJsonPath('data.accounts.0.name', 'GTBank')
        ->assertJsonPath('data.accounts.0.converted', 100000)
        ->assertJsonStructure(['data' => ['trend' => [['date', 'netWorth']], 'changeAmount', 'changePercent', 'currentByCurrency', 'excludedCurrencies']]);
});

test('net worth only takes the ranges the web offers', function () {
    $this->getJson('/api/v1/net-worth?range=7')->assertUnprocessable()->assertJsonValidationErrors('range');
});

test('cash flow projects balances 90 days ahead from schedules', function () {
    Transaction::factory()->for($this->user)->for($this->account)->income()->create(['amount' => 50000, 'currency' => 'NGN', 'transaction_date' => '2026-12-01']);
    RecurringTransaction::create([
        'user_id' => $this->user->id, 'account_id' => $this->account->id, 'type' => 'expense', 'amount' => 10000,
        'description' => 'Rent share', 'frequency' => 'monthly', 'next_due_date' => '2026-12-20', 'is_active' => true,
    ]);

    $this->getJson('/api/v1/cash-flow')
        ->assertOk()
        ->assertJsonPath('data.horizon', 90)
        ->assertJsonPath('data.milestones.NGN.start', 50000)
        ->assertJsonPath('data.milestones.NGN.day30', 40000)
        ->assertJsonPath('data.upcoming.NGN.0.description', 'Rent share')
        ->assertJsonPath('data.upcoming.NGN.0.balance', 40000);
});

test('another user\'s money never appears', function () {
    Transaction::factory()->create(['amount' => 999, 'type' => 'income']);

    $this->getJson('/api/v1/cash-flow')->assertOk()->assertJsonPath('data.milestones.NGN.start', 0);
    $this->getJson('/api/v1/net-worth')->assertOk()->assertJsonPath('data.currentTotal', 0);
});
