<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Support\Percentages;

test('percentages add up to exactly 100', function () {
    // Thirds round to 33.3 each on their own: 99.9 in all.
    expect(Percentages::of([1, 1, 1]))->toBe([33.4, 33.3, 33.3])
        ->and(array_sum(Percentages::of([1, 1, 1])))->toEqualWithDelta(100, 1e-9)
        ->and(Percentages::of(['a' => 2, 'b' => 1, 'c' => 1, 'd' => 1, 'e' => 1, 'f' => 1]))
        ->toBe(['a' => 28.5, 'b' => 14.3, 'c' => 14.3, 'd' => 14.3, 'e' => 14.3, 'f' => 14.3]);
});

test('exact shares are left alone and an empty total gives zeros', function () {
    expect(Percentages::of([50, 25, 25]))->toBe([50.0, 25.0, 25.0])
        ->and(Percentages::of([0, 0]))->toBe([0.0, 0.0]);
});

test('report category shares add up to 100 in each currency', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $usd = Account::factory()->create(['currency' => 'USD']);
    $user = $usd->user;
    $ngn = Account::factory()->create(['user_id' => $user->id, 'currency' => 'NGN']);

    foreach ([[$usd, 10], [$usd, 10], [$usd, 10], [$ngn, 500]] as $i => [$account, $amount]) {
        $category = Category::factory()->create(['user_id' => $user->id, 'name' => "Cat {$i}", 'type' => 'expense']);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => $amount,
            'transaction_date' => '2026-12-10',
        ]);
    }

    $this->actingAs($user)->get(route('reports.index'))
        ->assertInertia(function ($page) {
            $rows = collect($page->toArray()['props']['categorySpending']);
            expect($rows->where('currency', 'USD')->sum('percentage'))->toEqualWithDelta(100, 1e-9)
                ->and($rows->where('currency', 'NGN')->pluck('percentage')->all())->toBe([100]);
        });
});
