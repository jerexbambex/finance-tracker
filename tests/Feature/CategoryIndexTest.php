<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;

test('categories carry their usage for the signed-in user only', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $account = Account::factory()->create(['currency' => 'EUR']);
    $user = $account->user;
    $category = Category::create(['user_id' => $user->id, 'name' => 'Coffee', 'type' => 'expense', 'is_active' => true]);

    $make = fn (float $amount, string $date, ?Account $acc = null) => Transaction::factory()->create([
        'account_id' => ($acc ?? $account)->id,
        'user_id' => ($acc ?? $account)->user_id,
        'category_id' => $category->id,
        'type' => 'expense',
        'amount' => $amount,
        'transaction_date' => $date,
    ]);

    $make(4.50, '2026-12-02');
    $make(3.00, '2026-12-10');
    $make(9.99, '2026-11-20'); // last month: counted, not in the month total

    // Someone else's spending in the same category must not leak in.
    $make(100, '2026-12-05', Account::factory()->create(['currency' => 'EUR']));

    $this->actingAs($user)->get('/categories')
        ->assertInertia(fn ($page) => $page
            ->where('monthLabel', 'December')
            ->where('expenseCategories', fn ($list) => collect($list)->contains(fn ($c) => $c['name'] === 'Coffee'
                && $c['transactions_count'] === 3
                && $c['month_totals'][0]['currency'] === 'EUR'
                && abs($c['month_totals'][0]['amount'] - 7.5) < 0.001))
        );
});
