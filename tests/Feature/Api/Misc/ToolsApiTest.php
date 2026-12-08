<?php

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\SavedFilter;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-08 12:00:00');
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    $this->account = Account::factory()->for($this->user)->create(['name' => 'GTBank Savings', 'currency' => 'NGN']);
    $this->food = Category::factory()->for($this->user)->create(['name' => 'Food', 'type' => 'expense']);
    Sanctum::actingAs($this->user);
});

function apiToolsSpend(array $attributes): Transaction
{
    return Transaction::factory()->for(test()->user)->for(test()->account)->create([
        'type' => 'expense', 'currency' => 'NGN', 'category_id' => test()->food->id, ...$attributes,
    ]);
}

test('budget recommendations average the last three full months, and one can be applied once', function () {
    apiToolsSpend(['amount' => 30000, 'transaction_date' => '2026-09-10']);
    apiToolsSpend(['amount' => 60000, 'transaction_date' => '2026-10-10']);
    apiToolsSpend(['amount' => 90000, 'transaction_date' => '2026-11-10']);
    apiToolsSpend(['amount' => 999999, 'transaction_date' => '2026-12-01']); // this month: left out

    $this->getJson('/api/v1/budgets/recommendations')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.categoryId', $this->food->id)
        ->assertJsonPath('data.0.avgSpending', 60000)
        ->assertJsonPath('data.0.recommendedAmount', 66000)
        ->assertJsonPath('data.0.monthly.2', ['month' => 'Nov', 'amount' => 90000]);

    $payload = ['categoryId' => $this->food->id, 'amount' => 66000, 'currency' => 'ngn'];
    $this->postJson('/api/v1/budgets/recommendations/apply', $payload)
        ->assertCreated()
        ->assertJsonPath('data.amount', 66000)
        ->assertJsonPath('data.currency', 'NGN');

    $this->postJson('/api/v1/budgets/recommendations/apply', $payload)->assertStatus(409);
    expect(Budget::count())->toBe(1);
    $this->getJson('/api/v1/budgets/recommendations')->assertJsonCount(0, 'data');
});

test('transactions are moved into a category in bulk, leaving splits alone', function () {
    $bills = Category::factory()->for($this->user)->create(['name' => 'Bills', 'type' => 'expense']);
    $a = apiToolsSpend(['amount' => 100, 'transaction_date' => '2026-12-01']);
    $b = apiToolsSpend(['amount' => 200, 'transaction_date' => '2026-12-02']);
    $split = apiToolsSpend(['amount' => 300, 'transaction_date' => '2026-12-03']);
    $split->splits()->create(['category_id' => $this->food->id, 'amount' => 300]);

    $this->postJson('/api/v1/transactions/bulk-categorize', ['ids' => [$a->id, $b->id, $split->id], 'categoryId' => $bills->id])
        ->assertOk()
        ->assertJsonPath('data', ['updated' => 2, 'skipped' => 1]);

    expect($a->fresh()->category_id)->toBe($bills->id)
        ->and($split->fresh()->category_id)->toBe($this->food->id);
});

test('bulk categorize refuses another user\'s transactions or categories', function () {
    $theirs = Transaction::factory()->create();
    $mine = apiToolsSpend(['amount' => 100, 'transaction_date' => '2026-12-01']);

    $this->postJson('/api/v1/transactions/bulk-categorize', ['ids' => [$theirs->id], 'categoryId' => $this->food->id])
        ->assertUnprocessable()->assertJsonValidationErrors('ids.0');
    $this->postJson('/api/v1/transactions/bulk-categorize', ['ids' => [$mine->id], 'categoryId' => Category::factory()->create()->id])
        ->assertUnprocessable()->assertJsonValidationErrors('categoryId');
});

test('saved filters are kept, listed and deleted, and only the owner sees them', function () {
    $id = $this->postJson('/api/v1/saved-filters', ['name' => 'Food this year', 'filters' => ['categoryId' => $this->food->id, 'from' => '2026-01-01']])
        ->assertCreated()
        ->assertJsonPath('data.filters.from', '2026-01-01')
        ->json('data.id');

    $this->getJson('/api/v1/saved-filters')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Food this year');

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/saved-filters')->assertJsonCount(0, 'data');
    $this->deleteJson("/api/v1/saved-filters/{$id}")->assertNotFound();

    Sanctum::actingAs($this->user);
    $this->deleteJson("/api/v1/saved-filters/{$id}")->assertOk();
    expect(SavedFilter::count())->toBe(0);
});

test('search finds the user\'s things by name, and nobody else\'s', function () {
    apiToolsSpend(['amount' => 4500, 'description' => 'Shoprite Lekki', 'transaction_date' => '2026-12-01']);
    Transaction::factory()->create(['description' => 'Shoprite Ikeja']);

    $this->getJson('/api/v1/search?q=shop')
        ->assertOk()
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.label', 'Shoprite Lekki');

    $this->getJson('/api/v1/search?q=gtbank')->assertJsonPath('data.accounts.0.label', 'GTBank Savings');
    $this->getJson('/api/v1/search?q=f')->assertOk()->assertJsonPath('data.categories', []);
});
