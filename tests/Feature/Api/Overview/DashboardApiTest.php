<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-11-20 12:00:00');
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    Sanctum::actingAs($this->user);
});

test('the dashboard has this month\'s totals against last month\'s, keyed by currency', function () {
    $food = Category::factory()->for($this->user)->create(['name' => 'Food']);
    Transaction::factory()->for($this->user)->for($this->account)->income()->create(['amount' => 5000, 'currency' => 'NGN', 'transaction_date' => '2026-11-02']);
    Transaction::factory()->for($this->user)->for($this->account)->expense()->create(['amount' => 1200, 'currency' => 'NGN', 'category_id' => $food->id, 'transaction_date' => '2026-11-05']);
    Transaction::factory()->for($this->user)->for($this->account)->expense()->create(['amount' => 800, 'currency' => 'NGN', 'transaction_date' => '2026-10-05']);

    $this->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.range', 'this-month')
        ->assertJsonPath('data.income.current.NGN', 5000)
        ->assertJsonPath('data.expenses.current.NGN', 1200)
        ->assertJsonPath('data.expenses.previous.NGN', 800)
        ->assertJsonPath('data.balancesByCurrency.NGN', 3000)
        ->assertJsonPath('data.categorySpending.0.name', 'Food')
        ->assertJsonCount(8, 'data.monthlyTrend')
        ->assertJsonCount(3, 'data.recentTransactions')
        ->assertJsonPath('data.accounts.0.id', $this->account->id)
        ->assertJsonStructure(['data' => ['netWorth' => ['total', 'baseCurrency'], 'budgets', 'goals', 'subscriptions', 'upcomingReminders', 'safeToSpend']]);
});

test('keys are camelCase', function () {
    $response = $this->getJson('/api/v1/dashboard')->assertOk();

    expect(json_encode($response->json('data')))->not->toMatch('/"[a-z]+_[a-z_]+":/');
});

test('an unknown range is refused', function () {
    $this->getJson('/api/v1/dashboard?range=forever')->assertUnprocessable()->assertJsonValidationErrors('range');
});

test('the dashboard shows only the user\'s own money', function () {
    Transaction::factory()->create(['amount' => 999, 'type' => 'income', 'transaction_date' => '2026-11-02']);

    $this->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.income.current', [])
        ->assertJsonCount(0, 'data.recentTransactions');
});
