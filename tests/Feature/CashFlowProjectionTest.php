<?php

use App\Models\Account;
use App\Models\RecurringTransaction;

test('projection runs to the end of the horizon and lists scheduled payments', function () {
    $this->travelTo('2026-12-04 09:00:00');

    $account = Account::factory()->create(['currency' => 'USD', 'balance' => 1000, 'name' => 'Main']);
    RecurringTransaction::create([
        'user_id' => $account->user_id,
        'account_id' => $account->id,
        'type' => 'expense',
        'amount' => 100,
        'description' => 'Rent',
        'frequency' => 'monthly',
        'next_due_date' => '2026-12-10',
        'is_active' => true,
    ]);

    $this->actingAs($account->user)->get('/cash-flow')
        ->assertInertia(fn ($page) => $page
            ->component('cash-flow/Index')
            // Today, three rent payments (Dec 10, Jan 10, Feb 10), then the horizon end.
            ->has('timelines.USD', 5)
            ->where('timelines.USD.4.date', '2027-03-04')
            ->where('timelines.USD.4.balance', 700)
            ->has('upcoming.USD', 3)
            ->where('upcoming.USD.0.description', 'Rent')
            ->where('upcoming.USD.0.account', 'Main')
            ->where('upcoming.USD.0.amount', -100)
            ->where('upcoming.USD.0.balance', 900)
            ->where('milestones.USD.day90', 700)
        );
});
