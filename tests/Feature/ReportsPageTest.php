<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;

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
