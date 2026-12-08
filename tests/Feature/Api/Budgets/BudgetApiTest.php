<?php

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-11-15 12:00:00');
    $this->user = User::factory()->create();
    $this->food = Category::factory()->for($this->user)->create(['name' => 'Food']);
    Sanctum::actingAs($this->user);
});

function apiBudget(array $attributes = []): Budget
{
    return Budget::create([
        'user_id' => test()->user->id, 'category_id' => test()->food->id, 'amount' => 1000, 'currency' => 'NGN',
        'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 11, 'is_active' => true,
        ...$attributes,
    ]);
}

test('creating a monthly budget defaults to this month', function () {
    $this->postJson('/api/v1/budgets', ['categoryId' => $this->food->id, 'amount' => 5000, 'currency' => 'NGN', 'periodType' => 'monthly'])
        ->assertCreated()
        ->assertJsonPath('data.periodYear', 2026)
        ->assertJsonPath('data.periodMonth', 11)
        ->assertJsonPath('data.category.name', 'Food')
        ->assertJsonPath('data.spent', 0);
});

test('a second budget for the same category and period is refused', function () {
    apiBudget();

    $this->postJson('/api/v1/budgets', ['categoryId' => $this->food->id, 'amount' => 5000, 'currency' => 'NGN', 'periodType' => 'monthly', 'periodYear' => 2026, 'periodMonth' => 11])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('categoryId');
});

test('editing a budget into another\'s period is refused', function () {
    apiBudget();
    $october = apiBudget(['period_month' => 10]);

    $this->putJson("/api/v1/budgets/{$october->id}", ['categoryId' => $this->food->id, 'amount' => 1, 'currency' => 'NGN', 'periodType' => 'monthly', 'periodYear' => 2026, 'periodMonth' => 11])
        ->assertUnprocessable();

    $this->putJson("/api/v1/budgets/{$october->id}", ['categoryId' => $this->food->id, 'amount' => 750, 'currency' => 'NGN', 'periodType' => 'monthly', 'periodYear' => 2026, 'periodMonth' => 10])
        ->assertOk()
        ->assertJsonPath('data.amount', 750);
});

test('lists this month\'s budgets with what has been spent', function () {
    $budget = apiBudget();
    apiBudget(['period_month' => 10]);
    apiBudget(['period_type' => 'yearly', 'period_month' => null, 'amount' => 12000]);
    $account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    Transaction::factory()->for($this->user)->for($account)->create(['category_id' => $this->food->id, 'amount' => 250, 'currency' => 'NGN', 'transaction_date' => '2026-11-03']);

    $response = $this->getJson('/api/v1/budgets')->assertOk()->assertJsonCount(2, 'data');

    expect(collect($response->json('data'))->firstWhere('id', $budget->id))
        ->spent->toEqual(250)
        ->remaining->toEqual(750)
        ->percentage->toEqual(25);

    $this->getJson('/api/v1/budgets?year=2026&month=10')->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/budgets?all=1')->assertJsonCount(3, 'data');
});

test('copies last month\'s budgets into this one', function () {
    apiBudget(['period_month' => 10]);

    $this->postJson('/api/v1/budgets/copy', ['fromYear' => 2026, 'fromMonth' => 10, 'toYear' => 2026, 'toMonth' => 11])
        ->assertOk()
        ->assertJsonPath('data.created', 1);

    $this->postJson('/api/v1/budgets/copy', ['fromYear' => 2026, 'fromMonth' => 10, 'toYear' => 2026])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('toMonth');
});

test('another user\'s budget is not found', function () {
    $theirs = Budget::create([
        'user_id' => User::factory()->create()->id, 'category_id' => $this->food->id, 'amount' => 1, 'currency' => 'NGN',
        'period_type' => 'yearly', 'period_year' => 2026, 'is_active' => true,
    ]);

    $this->getJson("/api/v1/budgets/{$theirs->id}")->assertNotFound();
    $this->deleteJson("/api/v1/budgets/{$theirs->id}")->assertNotFound();
});
