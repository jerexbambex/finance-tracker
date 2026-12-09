<?php

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Services\OnboardingChecklist;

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

test('the web can open an account overdrawn and change its opening balance', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('accounts.store'), ['name' => 'Overdraft', 'type' => 'checking', 'balance' => -80, 'currency' => 'CAD'])
        ->assertRedirect(route('accounts.index'));
    $account = $user->accounts()->sole();
    expect($account->balance)->toEqual(-80.0);

    $this->actingAs($user)->get(route('accounts.edit', $account))
        ->assertInertia(fn ($page) => $page->where('openingBalance', ['amount' => -80, 'date' => now()->toDateString()]));

    $this->actingAs($user)->put(route('accounts.opening-balance', $account), ['amount' => 250.5, 'date' => '2026-10-31'])
        ->assertSessionHas('success', 'Opening balance updated.');
    expect($account->fresh()->balance)->toEqual(250.5);

    $other = User::factory()->create();
    $this->actingAs($other)->put(route('accounts.opening-balance', $account), ['amount' => 1, 'date' => '2026-10-31'])->assertForbidden();
});

test('an opening balance is edited on its account, not as a transaction', function () {
    $account = Account::factory()->create();
    $opening = Transaction::factory()->create(['account_id' => $account->id, 'user_id' => $account->user_id, 'type' => 'opening', 'amount' => 10]);

    $this->actingAs($account->user)->get(route('transactions.edit', $opening))->assertRedirect(route('accounts.edit', $account));
    $this->actingAs($account->user)->put(route('transactions.update', $opening), [
        'account_id' => $account->id, 'type' => 'income', 'amount' => 10, 'description' => 'x', 'transaction_date' => '2026-10-01',
    ])->assertForbidden();
});

test('the web opening balance form is checked, and defaults before the first transaction', function () {
    $account = Account::factory()->create();
    Transaction::factory()->create(['account_id' => $account->id, 'user_id' => $account->user_id, 'type' => 'expense', 'amount' => 40, 'transaction_date' => '2026-11-01']);

    $this->actingAs($account->user)->get(route('accounts.edit', $account))
        ->assertInertia(fn ($page) => $page->where('openingBalance', null)->where('firstTransactionDate', '2026-11-01'));

    $this->actingAs($account->user)->put(route('accounts.opening-balance', $account), ['amount' => 'x', 'date' => '01/12/2026'])
        ->assertSessionHasErrors(['amount', 'date']);
    $this->actingAs($account->user)->put(route('accounts.opening-balance', $account), ['amount' => 500, 'date' => '2026-12-01'])
        ->assertSessionHasErrors('date');
    expect($account->transactions()->where('type', 'opening')->exists())->toBeFalse();

    $this->actingAs($account->user)->put(route('accounts.opening-balance', $account), ['amount' => 0, 'date' => '2026-10-31'])
        ->assertSessionHas('success', 'Opening balance removed.');
});

test('a transfer leg has no edit page', function () {
    $account = Account::factory()->create();
    $leg = Transaction::factory()->create(['account_id' => $account->id, 'user_id' => $account->user_id, 'type' => 'transfer', 'transfer_direction' => 'out', 'amount' => 10]);

    $this->actingAs($account->user)->get(route('transactions.edit', $leg))->assertForbidden();
});

test('balance-only transactions don\'t tick off recording spending', function () {
    $account = Account::factory()->create();
    Transaction::factory()->create(['account_id' => $account->id, 'user_id' => $account->user_id, 'type' => 'adjustment', 'amount' => 10]);

    $step = collect(app(OnboardingChecklist::class)->for($account->user)['steps'] ?? [])->firstWhere('id', 'transaction');
    expect($step['done'] ?? null)->toBeFalse();
});
