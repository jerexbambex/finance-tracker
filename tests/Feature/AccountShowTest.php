<?php

use App\Models\Account;
use App\Models\Transaction;

test('account page shows the latest 20 transactions and this month in and out', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $account = Account::factory()->create(['currency' => 'USD']);
    $make = fn (array $attrs) => Transaction::factory()->create(array_merge([
        'account_id' => $account->id,
        'user_id' => $account->user_id,
        'transaction_date' => '2026-12-05',
    ], $attrs));

    $make(['type' => 'income', 'amount' => 1000]);
    $make(['type' => 'expense', 'amount' => 150]);
    $make(['type' => 'transfer', 'transfer_direction' => 'out', 'amount' => 100]);
    $make(['type' => 'transfer', 'transfer_direction' => 'in', 'amount' => 40]);
    // Last month: not part of this month's totals.
    $make(['type' => 'expense', 'amount' => 999, 'transaction_date' => '2026-11-20']);

    for ($i = 0; $i < 20; $i++) {
        $make(['type' => 'expense', 'amount' => 1, 'transaction_date' => '2026-10-01']);
    }

    $this->actingAs($account->user)->get("/accounts/{$account->id}")
        ->assertInertia(fn ($page) => $page
            ->component('accounts/Show')
            ->has('account.transactions', 20)
            ->where('account.transactions_count', 25)
            ->where('monthStats.in', 1040)
            ->where('monthStats.out', 250)
            ->where('monthStats.label', 'December 2026')
        );
});
