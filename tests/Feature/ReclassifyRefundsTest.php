<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'USD', 'balance' => 0]);
    $this->shopping = Category::factory()->for($this->user)->create(['name' => 'Shopping', 'type' => 'expense']);
    $this->other = Category::factory()->for($this->user)->create(['name' => 'Other income', 'type' => 'income']);
    $this->row = fn (array $attrs) => Transaction::factory()->create([
        'user_id' => $this->user->id, 'account_id' => $this->account->id, 'currency' => 'USD',
        'transaction_date' => '2026-11-03', ...$attrs,
    ]);
});

test('lists income that reads as a refund and changes nothing without --apply', function () {
    ($this->row)(['type' => 'income', 'amount' => 40, 'description' => 'Amazon REFUND', 'category_id' => $this->other->id]);

    $this->artisan('transactions:reclassify-refunds')
        ->expectsOutputToContain('1 would change')
        ->assertSuccessful();

    expect(Transaction::where('type', 'refund')->count())->toBe(0);
});

test('re-files them as refunds under spending, leaving balances and other income alone', function () {
    ($this->row)(['type' => 'expense', 'amount' => 100, 'description' => 'Amazon order', 'category_id' => $this->shopping->id]);
    $refund = ($this->row)(['type' => 'income', 'amount' => 40, 'description' => 'Amazon order refund', 'category_id' => $this->other->id]);
    $kept = ($this->row)(['type' => 'expense', 'amount' => 10, 'description' => 'x', 'category_id' => $this->shopping->id]);
    $reversal = ($this->row)(['type' => 'income', 'amount' => 5, 'description' => 'POS reversal', 'category_id' => $this->shopping->id]);
    $salary = ($this->row)(['type' => 'income', 'amount' => 900, 'description' => 'Salary', 'category_id' => $this->other->id]);
    $before = $this->account->fresh()->balance;

    $this->artisan('transactions:reclassify-refunds', ['--apply' => true])->assertSuccessful();

    expect($refund->fresh()->type)->toBe('refund')
        ->and($refund->fresh()->category_id)->toBe($this->shopping->id)   // from history, not the income category
        ->and($reversal->fresh()->type)->toBe('refund')
        ->and($reversal->fresh()->category_id)->toBe($this->shopping->id) // already a spending category: kept
        ->and($salary->fresh()->type)->toBe('income')
        ->and($kept->fresh()->type)->toBe('expense')
        ->and($this->account->fresh()->balance)->toEqual($before);
});

test('can be limited to one user', function () {
    ($this->row)(['type' => 'income', 'amount' => 40, 'description' => 'Refund']);
    $someone = User::factory()->create();
    $theirs = Account::factory()->for($someone)->create();
    Transaction::factory()->create(['user_id' => $someone->id, 'account_id' => $theirs->id, 'type' => 'income', 'description' => 'Refund']);

    $this->artisan('transactions:reclassify-refunds', ['--apply' => true, '--user' => $this->user->email])->assertSuccessful();

    expect(Transaction::where('user_id', $this->user->id)->value('type'))->toBe('refund')
        ->and(Transaction::where('user_id', $someone->id)->value('type'))->toBe('income');
});

test('split income is left alone', function () {
    $split = ($this->row)(['type' => 'income', 'amount' => 40, 'description' => 'Refund', 'category_id' => $this->other->id]);
    $split->splits()->create(['category_id' => $this->other->id, 'amount' => 40]);

    $this->artisan('transactions:reclassify-refunds', ['--apply' => true])->assertSuccessful();

    expect($split->fresh()->type)->toBe('income');
});
