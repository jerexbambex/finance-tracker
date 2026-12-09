<?php

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\BudgetExceededNotification;
use App\Services\BudgetAlerts;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-15 12:00:00');
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    $this->food = Category::factory()->for($this->user)->create(['name' => 'Food', 'type' => 'expense']);
    $this->salary = Category::factory()->for($this->user)->create(['name' => 'Salary', 'type' => 'income']);
    Sanctum::actingAs($this->user);
});

function refundPayload(array $overrides = []): array
{
    return [
        'accountId' => test()->account->id,
        'categoryId' => test()->food->id,
        'type' => 'refund',
        'amount' => 300,
        'description' => 'Returned groceries',
        'date' => '2026-12-05',
        ...$overrides,
    ];
}

test('a refund adds to the balance and comes off its category\'s budget', function () {
    $budget = Budget::create([
        'user_id' => $this->user->id, 'category_id' => $this->food->id, 'amount' => 1000, 'currency' => 'NGN',
        'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 12, 'is_active' => true,
    ]);
    $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense', 'amount' => 800, 'description' => 'Groceries']))->assertCreated();

    $this->postJson('/api/v1/transactions', refundPayload())
        ->assertCreated()
        ->assertJsonPath('data.type', 'refund')
        ->assertJsonPath('data.amount', 300);

    expect($this->account->fresh()->balance)->toEqual(-500.0)
        ->and($budget->getSpentAmount())->toEqual(500.0);

    $this->getJson("/api/v1/budgets/{$budget->id}")->assertOk()->assertJsonPath('data.spent', 500);
});

test('reports count a refund against spending, never as income', function () {
    $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense', 'amount' => 800]))->assertCreated();
    $this->postJson('/api/v1/transactions', refundPayload())->assertCreated();

    $this->getJson('/api/v1/reports?startDate=2026-12-01&endDate=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.totalExpenseByCurrency.NGN', 500)
        ->assertJsonPath('data.totalIncomeByCurrency', [])
        ->assertJsonPath('data.categorySpending.0.amount', 500)
        ->assertJsonPath('data.categorySpending.0.count', 1);
});

test('a category refunded more than was spent shows no spend, not negative spend', function () {
    $this->postJson('/api/v1/transactions', refundPayload())->assertCreated();

    $budget = Budget::create([
        'user_id' => $this->user->id, 'category_id' => $this->food->id, 'amount' => 1000, 'currency' => 'NGN',
        'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 12, 'is_active' => true,
    ]);

    expect($budget->getSpentAmount())->toEqual(0.0);
    $this->getJson('/api/v1/reports?startDate=2026-12-01&endDate=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.categorySpending', []);
});

test('a refund must go to a spending category and can\'t be split', function () {
    $this->postJson('/api/v1/transactions', refundPayload(['categoryId' => $this->salary->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('categoryId');

    $this->postJson('/api/v1/transactions', refundPayload(['splits' => [['categoryId' => $this->food->id, 'amount' => 300]]]))
        ->assertUnprocessable()->assertJsonValidationErrors('splits');

    // Income still takes an income category: the check is only for refunds.
    $this->postJson('/api/v1/transactions', refundPayload(['type' => 'income', 'categoryId' => $this->salary->id]))->assertCreated();
    // A refund with no category is allowed, like any other transaction.
    $this->postJson('/api/v1/transactions', refundPayload(['categoryId' => null]))->assertCreated();
});

test('editing an expense into a refund swings the balance by twice the amount', function () {
    $id = $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense']))->assertCreated()->json('data.id');
    expect($this->account->fresh()->balance)->toEqual(-300.0);

    $this->putJson("/api/v1/transactions/{$id}", refundPayload())->assertOk()->assertJsonPath('data.type', 'refund');

    expect($this->account->fresh()->balance)->toEqual(300.0);
});

test('refunds can be listed by type, and search marks them as money in', function () {
    $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense', 'description' => 'Groceries']))->assertCreated();
    $this->postJson('/api/v1/transactions', refundPayload())->assertCreated();

    $this->getJson('/api/v1/transactions?type=refund')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.description', 'Returned groceries');

    expect(Transaction::signedBalanceDelta('refund', null, 100))->toBe(100);
});

test('a refund is suggested a spending category', function () {
    $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense', 'description' => 'Shoprite']))->assertCreated();

    $this->getJson('/api/v1/transactions/suggest-category?description=Shoprite&type=refund')
        ->assertOk()
        ->assertJsonPath('data.suggestion.categoryId', $this->food->id);
});

test('bulk categorize leaves a refund out of an income category', function () {
    $refund = $this->postJson('/api/v1/transactions', refundPayload())->json('data.id');
    $expense = $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense']))->json('data.id');

    $this->postJson('/api/v1/transactions/bulk-categorize', ['ids' => [$refund, $expense], 'categoryId' => $this->salary->id])
        ->assertOk()
        ->assertJsonPath('data.updated', 1)
        ->assertJsonPath('data.skipped', 1);

    expect(Transaction::find($refund)->category_id)->toBe($this->food->id);
});

test('turning a split expense into a refund drops its splits, even when the edit leaves them out', function () {
    $drinks = Category::factory()->for($this->user)->create(['type' => 'expense']);
    $id = $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense', 'splits' => [
        ['categoryId' => $this->food->id, 'amount' => 200],
        ['categoryId' => $drinks->id, 'amount' => 100],
    ]]))->assertCreated()->json('data.id');

    $payload = refundPayload();
    unset($payload['splits']);
    $this->putJson("/api/v1/transactions/{$id}", $payload)->assertOk();

    expect(Transaction::find($id)->splits()->count())->toBe(0);
});

test('deleting a refund re-checks the budget it was taking spending off', function () {
    Notification::fake();
    $this->travelTo('2026-12-31 18:00:00'); // month end: no projected overspend
    $budget = Budget::create([
        'user_id' => $this->user->id, 'category_id' => $this->food->id, 'amount' => 1000, 'currency' => 'NGN',
        'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 12, 'is_active' => true,
    ]);
    $refund = $this->postJson('/api/v1/transactions', refundPayload(['amount' => 400]))->json('data.id');
    $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense', 'amount' => 1000]))->assertCreated();
    expect((int) $budget->fresh()->alert_level)->toBeLessThan(BudgetAlerts::EXCEEDED); // 1,000 less 400

    $this->deleteJson("/api/v1/transactions/{$refund}")->assertOk();

    expect((int) $budget->fresh()->alert_level)->toBe(BudgetAlerts::EXCEEDED);
    Notification::assertSentTo($this->user, BudgetExceededNotification::class, fn ($n) => $n->level === BudgetAlerts::EXCEEDED);
});

test('a month refunded more than it spent shows nothing spent, not a negative', function () {
    $this->postJson('/api/v1/transactions', refundPayload())->assertCreated();

    $this->getJson('/api/v1/reports?startDate=2026-12-01&endDate=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.totalExpenseByCurrency.NGN', 0);
});

test('the mobile export can be filtered to refunds', function () {
    $this->postJson('/api/v1/transactions', refundPayload())->assertCreated();
    $this->postJson('/api/v1/transactions', refundPayload(['type' => 'expense', 'description' => 'Groceries']))->assertCreated();

    $csv = $this->get('/api/v1/exports/transactions?type=refund')->assertOk()->streamedContent();

    expect($csv)->toContain('Returned groceries')->not->toContain('Groceries,');
});
