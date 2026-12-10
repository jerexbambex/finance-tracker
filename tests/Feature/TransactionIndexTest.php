<?php

use App\Models\Account;
use App\Models\Transaction;

// The list opens on the last 28 days: 2026-10-29 to today.
beforeEach(fn () => $this->travelTo('2026-11-25 12:00:00'));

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

    $this->actingAs($account->user)->get('/transactions?range=all&sort=amount_desc&per_page=10')
        ->assertInertia(fn ($page) => $page
            ->where('transactions.per_page', 10)
            ->where('transactions.data.0.description', 'Large')
            ->where('transactions.data.2.description', 'Small')
        );

    $this->actingAs($account->user)->get('/transactions')
        ->assertInertia(fn ($page) => $page
            ->where('transactions.per_page', 50)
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
            ->where('transactions.per_page', 50)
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

test('the list opens on the last 28 days, with presets and custom ranges', function () {
    $account = Account::factory()->create();
    indexTxn($account, 'expense', 1, '2026-11-25', 'Today');
    indexTxn($account, 'expense', 1, '2026-10-29', 'Day 28');
    indexTxn($account, 'expense', 1, '2026-10-28', 'Day 29');
    indexTxn($account, 'expense', 1, '2026-08-01', 'August');
    indexTxn($account, 'expense', 1, '2026-12-01', 'Future');

    $descriptions = fn (string $url) => collect(
        $this->actingAs($account->user)->get($url)->viewData('page')['props']['transactions']['data']
    )->pluck('description')->all();

    expect($descriptions('/transactions'))->toBe(['Future', 'Today', 'Day 28'])
        ->and($descriptions('/transactions?range=month'))->toBe(['Future', 'Today'])
        ->and($descriptions('/transactions?range=3m'))->toBe(['Future', 'Today', 'Day 28', 'Day 29'])
        ->and($descriptions('/transactions?range=all'))->toBe(['Future', 'Today', 'Day 28', 'Day 29', 'August'])
        ->and($descriptions('/transactions?range=bogus'))->toBe(['Future', 'Today', 'Day 28'])
        // Explicit dates win over the preset.
        ->and($descriptions('/transactions?date_from=2026-08-01&date_to=2026-10-28'))->toBe(['Day 29', 'August']);

    $this->actingAs($account->user)->get('/transactions')
        ->assertInertia(fn ($page) => $page->where('range', '28d'));
    $this->actingAs($account->user)->get('/transactions?date_from=2026-08-01')
        ->assertInertia(fn ($page) => $page->where('range', 'custom'));
});

test('load older continues after the last row, with ties on the same day kept in order', function () {
    $account = Account::factory()->create();
    foreach (range(1, 12) as $i) {
        indexTxn($account, 'expense', $i, $i <= 6 ? '2026-11-20' : '2026-11-10', "Row {$i}");
    }

    $props = fn (string $url) => $this->actingAs($account->user)->get($url)->viewData('page')['props']['transactions'];

    $everything = collect($props('/transactions?per_page=20')['data'])->pluck('id');
    expect($everything)->toHaveCount(12);

    // Ten at a time: two batches, every row once, in the same order.
    $first = $props('/transactions?per_page=10');
    expect($first['data'])->toHaveCount(10)->and($first['next_cursor'])->not->toBeNull();

    $second = $props('/transactions?per_page=10&cursor='.$first['next_cursor']);
    expect($second['data'])->toHaveCount(2)->and($second['next_cursor'])->toBeNull();

    expect(collect($first['data'])->merge($second['data'])->pluck('id')->all())->toBe($everything->all());
});

test('the total is deferred and counts every match in the range', function () {
    $account = Account::factory()->create();
    indexTxn($account, 'expense', 1, '2026-11-20', 'In range');
    indexTxn($account, 'expense', 1, '2026-01-01', 'Out of range');

    $this->actingAs($account->user)->get('/transactions')
        ->assertInertia(fn ($page) => $page
            ->missing('total')
            ->loadDeferredProps(fn ($reload) => $reload->where('total', 1))
        );
});

test('purchases show how much of them was refunded', function () {
    $account = Account::factory()->create();
    $purchase = Transaction::factory()->create([
        'account_id' => $account->id, 'user_id' => $account->user_id,
        'type' => 'expense', 'amount' => 50, 'transaction_date' => '2026-11-20', 'description' => 'Shoes',
    ]);
    foreach ([10, 5.5] as $amount) {
        Transaction::factory()->create([
            'account_id' => $account->id, 'user_id' => $account->user_id, 'refund_of_id' => $purchase->id,
            'type' => 'refund', 'amount' => $amount, 'transaction_date' => '2026-11-21', 'description' => 'Refund',
        ]);
    }

    $rows = collect($this->actingAs($account->user)->get('/transactions')->viewData('page')['props']['transactions']['data'])
        ->keyBy('description');

    expect($rows['Shoes']['refunded_cents'])->toBe(1550)
        ->and($rows['Refund']['refunded_cents'])->toBeNull();
});

test('load older sorted by amount continues from the right row', function () {
    $account = Account::factory()->create();
    foreach (range(1, 12) as $i) {
        indexTxn($account, 'expense', $i * 10, '2026-11-20', "Row {$i}");
    }

    $props = fn (string $url) => $this->actingAs($account->user)->get($url)->viewData('page')['props']['transactions'];

    $first = $props('/transactions?sort=amount_desc&per_page=10');
    $second = $props('/transactions?sort=amount_desc&per_page=10&cursor='.$first['next_cursor']);

    expect(collect($first['data'])->merge($second['data'])->pluck('amount')->all())
        ->toEqual([120, 110, 100, 90, 80, 70, 60, 50, 40, 30, 20, 10]);
});

test('filters that don\'t parse are ignored rather than failing the page', function () {
    $account = Account::factory()->create();
    indexTxn($account, 'expense', 5, '2026-11-20', 'Coffee');

    foreach (['date_from=foo', 'date_to=not-a-date', 'amount_min=abc', 'amount_max=%5B%5D'] as $query) {
        $this->actingAs($account->user)->get("/transactions?{$query}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('transactions.data', 1));
    }
});
