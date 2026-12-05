<?php

use App\Models\Account;
use App\Models\Transaction;

function indexTxn(Account $account, string $type, float $amount, string $date, string $description): void
{
    Transaction::factory()->create([
        'account_id' => $account->id,
        'user_id' => $account->user_id,
        'type' => $type,
        'amount' => $amount,
        'transaction_date' => $date,
        'description' => $description,
    ]);
}

test('transactions are sorted server-side across pages', function () {
    $account = Account::factory()->create(['currency' => 'USD']);
    indexTxn($account, 'expense', 5, '2026-11-01', 'Small');
    indexTxn($account, 'expense', 500, '2026-10-01', 'Large');
    indexTxn($account, 'income', 50, '2026-11-20', 'Middle');

    $this->actingAs($account->user)->get('/transactions?sort=amount_desc&per_page=10')
        ->assertInertia(fn ($page) => $page
            ->where('transactions.per_page', 10)
            ->where('transactions.data.0.description', 'Large')
            ->where('transactions.data.2.description', 'Small')
        );

    $this->actingAs($account->user)->get('/transactions')
        ->assertInertia(fn ($page) => $page
            ->where('transactions.per_page', 20)
            ->where('transactions.data.0.description', 'Middle')
            ->missing('chartData')
        );
});

test('unknown sort and page size values fall back to the defaults', function () {
    $account = Account::factory()->create();
    indexTxn($account, 'expense', 5, '2026-11-01', 'Older');
    indexTxn($account, 'expense', 9, '2026-11-02', 'Newer');

    $this->actingAs($account->user)->get('/transactions?sort=id;drop&per_page=100000')
        ->assertInertia(fn ($page) => $page
            ->where('transactions.per_page', 20)
            ->where('transactions.data.0.description', 'Newer')
        );
});

test('the type tab filters transactions', function () {
    $account = Account::factory()->create();
    indexTxn($account, 'expense', 5, '2026-11-01', 'Coffee');
    indexTxn($account, 'income', 9, '2026-11-02', 'Salary');

    $this->actingAs($account->user)->get('/transactions?type=income')
        ->assertInertia(fn ($page) => $page
            ->has('transactions.data', 1)
            ->where('transactions.data.0.description', 'Salary')
        );
});

test('duplicate prefills the create form from your own transaction only', function () {
    $account = Account::factory()->create();
    $source = Transaction::factory()->create([
        'account_id' => $account->id,
        'user_id' => $account->user_id,
        'type' => 'expense',
        'amount' => 42.5,
        'description' => 'Weekly shop',
    ]);

    $this->actingAs($account->user)->get("/transactions/create?duplicate_id={$source->id}")
        ->assertInertia(fn ($page) => $page
            ->where('duplicate.description', 'Weekly shop')
            ->where('duplicate.amount', 42.5)
            ->where('duplicate.account_id', $account->id)
        );

    $stranger = Account::factory()->create();
    $this->actingAs($stranger->user)->get("/transactions/create?duplicate_id={$source->id}")
        ->assertInertia(fn ($page) => $page->where('duplicate', null));
});
