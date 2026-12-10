<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create();
    Sanctum::actingAs($this->user);
});

function apiSpend(float $amount, string $date, array $extra = []): Transaction
{
    return Transaction::factory()->for(test()->user)->for(test()->account)->create([
        'amount' => $amount, 'transaction_date' => $date, ...$extra,
    ]);
}

test('pages newest first, with pagination details', function () {
    apiSpend(10, '2026-11-01');
    apiSpend(20, '2026-11-03');
    apiSpend(30, '2026-11-02');
    Transaction::factory()->create();

    $this->getJson('/api/v1/transactions?perPage=2')
        ->assertOk()
        ->assertJsonPath('data.*.amount', [20, 30])
        ->assertJsonPath('pagination', ['currentPage' => 1, 'perPage' => 2, 'total' => 3, 'lastPage' => 2]);
});

test('filters by date, type, category, search and amount', function () {
    $food = Category::factory()->for($this->user)->create();
    apiSpend(5, '2026-10-30', ['description' => 'Old coffee']);
    apiSpend(50, '2026-11-05', ['description' => 'Groceries', 'category_id' => $food->id]);
    apiSpend(500, '2026-11-06', ['description' => 'Salary', 'type' => 'income']);

    $this->getJson('/api/v1/transactions?dateFrom=2026-11-01&dateTo=2026-11-30')->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/transactions?type=income')->assertJsonPath('data.*.description', ['Salary']);
    $this->getJson("/api/v1/transactions?categoryId={$food->id}")->assertJsonPath('data.*.description', ['Groceries']);
    $this->getJson('/api/v1/transactions?search=coff')->assertJsonPath('data.*.description', ['Old coffee']);
    $this->getJson('/api/v1/transactions?amountMin=10&amountMax=100')->assertJsonPath('data.*.description', ['Groceries']);
    $this->getJson('/api/v1/transactions?sort=amount_asc')->assertJsonPath('data.*.amount', [5, 50, 500]);
});

test('bad filters are refused', function () {
    $this->getJson('/api/v1/transactions?perPage=1000&sort=random&dateFrom=nope')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['perPage', 'sort', 'dateFrom']);
});

test('suggests the category used for a similar description before', function () {
    $food = Category::factory()->for($this->user)->create(['name' => 'Food']);
    apiSpend(10, '2026-11-01', ['description' => 'Chicken Republic', 'category_id' => $food->id]);

    $this->getJson('/api/v1/transactions/suggest-category?description=chicken%20republic%20ikeja&type=expense')
        ->assertOk()
        ->assertJsonPath('data.suggestion.categoryId', $food->id);
});

test('pages by cursor when asked, without counting every match', function () {
    foreach (range(1, 5) as $i) {
        apiSpend($i, $i <= 3 ? '2026-11-05' : '2026-11-01');
    }
    $all = $this->getJson('/api/v1/transactions?perPage=10')->json('data.*.id');

    $first = $this->getJson('/api/v1/transactions?perPage=2&cursor=')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('pagination.perPage', 2)
        ->assertJsonPath('pagination.hasMore', true)
        ->assertJsonMissingPath('pagination.total');

    $ids = $first->json('data.*.id');
    $cursor = $first->json('pagination.nextCursor');
    while ($cursor) {
        $next = $this->getJson('/api/v1/transactions?perPage=2&cursor='.urlencode($cursor))->assertOk();
        $ids = [...$ids, ...$next->json('data.*.id')];
        $cursor = $next->json('pagination.nextCursor');
    }

    expect($ids)->toBe($all);
    $this->getJson('/api/v1/transactions?cursor=&page=2')->assertUnprocessable();
});

test('a date range includes its last day', function () {
    apiSpend(5, '2026-11-30');
    apiSpend(5, '2026-12-01');

    $this->getJson('/api/v1/transactions?dateFrom=2026-11-01&dateTo=2026-11-30')->assertJsonCount(1, 'data');
});

test('purchases in the list carry how much was refunded', function () {
    $purchase = apiSpend(40, '2026-11-01', ['type' => 'expense']);
    apiSpend(15, '2026-11-02', ['type' => 'refund', 'refund_of_id' => $purchase->id]);

    $rows = collect($this->getJson('/api/v1/transactions')->json('data'))->keyBy('id');
    expect($rows[$purchase->id]['refundedAmount'] ?? null)->toEqual(15);
});

test('a range preset sets the start date in the user\'s timezone', function () {
    // 01:00 UTC on Nov 25 is still Nov 24 in Winnipeg.
    $this->travelTo('2026-11-25 01:00:00');
    $this->user->forceFill(['timezone' => 'America/Winnipeg'])->save();

    apiSpend(1, '2026-11-26', ['description' => 'Future']);
    apiSpend(1, '2026-10-28', ['description' => 'Day 28']);
    apiSpend(1, '2026-10-27', ['description' => 'Day 29']);
    apiSpend(1, '2026-11-01', ['description' => 'This month']);
    apiSpend(1, '2026-08-25', ['description' => 'August 25']);
    apiSpend(1, '2026-08-24', ['description' => 'August 24']);

    $descriptions = fn (string $query) => $this->getJson('/api/v1/transactions?perPage=50&'.$query)
        ->assertOk()->json('data.*.description');

    expect($descriptions('range=28d'))->toBe(['Future', 'This month', 'Day 28'])
        ->and($descriptions('range=month'))->toBe(['Future', 'This month'])
        ->and($descriptions('range=3m'))->toBe(['Future', 'This month', 'Day 28', 'Day 29', 'August 25'])
        ->and($descriptions('range=all'))->toHaveCount(6)
        // Without a range or dates, the API still lists all time.
        ->and($descriptions(''))->toHaveCount(6)
        // A range combines with an end date and with cursor paging.
        ->and($descriptions('range=3m&dateTo=2026-10-31'))->toBe(['Day 28', 'Day 29', 'August 25'])
        ->and($descriptions('range=28d&cursor='))->toBe(['Future', 'This month', 'Day 28']);

    $this->getJson('/api/v1/transactions?range=28d&dateFrom=2026-01-01')->assertUnprocessable()->assertJsonValidationErrors('range');
    $this->getJson('/api/v1/transactions?range=week')->assertUnprocessable()->assertJsonValidationErrors('range');
});

test('cursor paging sorted by amount continues from the right row', function () {
    foreach ([500, 300, 300, 50, 5] as $amount) {
        apiSpend($amount, '2026-11-01');
    }

    $amounts = [];
    $cursor = '';
    do {
        $page = $this->getJson('/api/v1/transactions?sort=amount_desc&perPage=2&cursor='.urlencode($cursor))->assertOk();
        $amounts = [...$amounts, ...$page->json('data.*.amount')];
        $cursor = $page->json('pagination.nextCursor');
    } while ($cursor);

    expect($amounts)->toEqual([500, 300, 300, 50, 5]);
});

test('the currency filter also finds transactions by their account\'s currency', function () {
    $naira = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    // Left behind in USD when the account's currency was changed.
    Transaction::factory()->for($this->user)->for($naira)->create(['currency' => 'USD', 'amount' => 7, 'transaction_date' => '2026-11-01']);

    $this->getJson('/api/v1/transactions?currency=NGN')->assertJsonCount(1, 'data');
});
