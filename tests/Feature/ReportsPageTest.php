<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;

test('reports page buckets spending by month on any database driver', function () {
    $this->travelTo('2026-11-15 12:00:00');
    $account = Account::factory()->create(['currency' => 'USD']);
    foreach ([['2026-11-03', 40], ['2026-11-20', 10], ['2025-11-05', 25]] as [$date, $amount]) {
        Transaction::factory()->create([
            'account_id' => $account->id,
            'user_id' => $account->user_id,
            'type' => 'expense',
            'amount' => $amount,
            'transaction_date' => $date,
        ]);
    }

    $this->actingAs($account->user)->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('monthlyTrends.11.month', 'Nov 2026')
            ->where('monthlyTrends.11.expense.USD', 50)
            ->where('yoyComparison.10.currentYear.USD', 50)
            ->where('yoyComparison.10.previousYear.USD', 25)
        );
});

test('budget recommendations average the last three months per category', function () {
    $this->travelTo('2026-11-15 12:00:00');
    $account = Account::factory()->create(['currency' => 'USD']);
    $category = Category::factory()->create(['user_id' => $account->user_id, 'type' => 'expense', 'is_active' => true]);
    foreach (['2026-09-10', '2026-10-10', '2026-11-10'] as $date) {
        Transaction::factory()->create([
            'account_id' => $account->id,
            'user_id' => $account->user_id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 30,
            'transaction_date' => $date,
        ]);
    }

    $this->actingAs($account->user)->get(route('budgets.recommendations'))->assertOk();
});

test('recommendations use the last three complete months in the main currency', function () {
    $this->travelTo('2026-12-04 12:00:00');
    $account = Account::factory()->create(['currency' => 'USD']);
    $category = Category::factory()->create(['user_id' => $account->user_id, 'type' => 'expense', 'is_active' => true, 'name' => 'Groceries']);

    $spend = fn (float $amount, string $date, string $currency = 'USD') => Transaction::factory()->create([
        'account_id' => $account->id,
        'user_id' => $account->user_id,
        'category_id' => $category->id,
        'type' => 'expense',
        'amount' => $amount,
        'currency' => $currency,
        'transaction_date' => $date,
    ]);

    $spend(300, '2026-09-10');
    $spend(600, '2026-10-10');
    $spend(900, '2026-11-10');
    $spend(5, '2026-11-12', 'EUR');   // other currency: not mixed in
    $spend(1, '2026-12-02');          // current, partial month: ignored
    $spend(9999, '2026-08-20');       // older than three months: ignored

    $this->actingAs($account->user)->get(route('budgets.recommendations'))
        ->assertInertia(fn ($page) => $page
            ->where('recommendations.0.category_name', 'Groceries')
            ->where('recommendations.0.currency', 'USD')
            ->where('recommendations.0.avg_spending', 600)
            ->where('recommendations.0.recommended_amount', 660)
            ->where('recommendations.0.monthly.0.month', 'Sep')
            ->where('recommendations.0.monthly.2.amount', 900)
        );
});

it('applies a budget suggestion only once per category and month', function () {
    $user = User::factory()->create();
    $category = Category::create(['name' => 'Coffee', 'type' => 'expense', 'is_active' => true, 'user_id' => $user->id]);
    $payload = ['category_id' => $category->id, 'amount' => '66.00', 'currency' => 'USD'];

    $this->actingAs($user)->from('/budgets/recommendations')
        ->post('/budgets/recommendations/apply', $payload)
        ->assertRedirect('/budgets/recommendations')
        ->assertSessionHas('success');

    // A second click (or a double submit) must not fail or add another budget.
    $this->actingAs($user)->from('/budgets/recommendations')
        ->post('/budgets/recommendations/apply', [...$payload, 'amount' => '99.00'])
        ->assertRedirect('/budgets/recommendations')
        ->assertSessionHas('error');

    expect($user->budgets()->count())->toBe(1)
        ->and((float) $user->budgets()->first()->amount)->toBe(66.0);
});
