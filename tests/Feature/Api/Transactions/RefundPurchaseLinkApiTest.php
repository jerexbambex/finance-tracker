<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    $this->shopping = Category::factory()->for($this->user)->create(['name' => 'Shopping', 'type' => 'expense']);
    Sanctum::actingAs($this->user);

    $this->purchase = $this->postJson('/api/v1/transactions', [
        'accountId' => $this->account->id, 'categoryId' => $this->shopping->id, 'type' => 'expense',
        'amount' => 100, 'description' => 'Shoes', 'date' => '2026-11-10',
    ])->assertCreated()->json('data.id');
});

function linkedRefund(array $overrides = []): array
{
    return [
        'accountId' => test()->account->id,
        'type' => 'refund',
        'amount' => 40,
        'description' => 'Shoes returned',
        'date' => '2026-11-20',
        'refundOfId' => test()->purchase,
        ...$overrides,
    ];
}

test('a refund linked to its purchase takes the purchase\'s category, and the purchase shows what came back', function () {
    $this->postJson('/api/v1/transactions', linkedRefund())
        ->assertCreated()
        ->assertJsonPath('data.refundOfId', $this->purchase)
        ->assertJsonPath('data.categoryId', $this->shopping->id)
        ->assertJsonPath('data.refundOf.description', 'Shoes');

    $this->getJson("/api/v1/transactions/{$this->purchase}")
        ->assertOk()
        ->assertJsonPath('data.refundedAmount', 40)
        ->assertJsonPath('data.refunds.0.description', 'Shoes returned');

    $this->getJson('/api/v1/transactions?type=expense')->assertOk()->assertJsonPath('data.0.refundedAmount', 40);
});

test('refunds can\'t give back more than the purchase cost', function () {
    $this->postJson('/api/v1/transactions', linkedRefund(['amount' => 70]))->assertCreated();

    $this->postJson('/api/v1/transactions', linkedRefund(['amount' => 31]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount' => 'Only NGN 30.00 of this purchase is left to refund.']);
    $this->postJson('/api/v1/transactions', linkedRefund(['amount' => 30]))->assertCreated();
    $this->postJson('/api/v1/transactions', linkedRefund(['amount' => 1]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount' => 'This purchase has already been refunded in full.']);
});

test('editing a refund counts everything but itself against the purchase', function () {
    $id = $this->postJson('/api/v1/transactions', linkedRefund(['amount' => 60]))->json('data.id');

    $this->putJson("/api/v1/transactions/{$id}", linkedRefund(['amount' => 100]))->assertOk();
    // Left out of the edit, the link stays.
    $payload = linkedRefund(['amount' => 90]);
    unset($payload['refundOfId']);
    $this->putJson("/api/v1/transactions/{$id}", $payload)->assertOk()->assertJsonPath('data.refundOfId', $this->purchase);
    // Sent as null, it goes.
    $this->putJson("/api/v1/transactions/{$id}", linkedRefund(['refundOfId' => null]))->assertOk()->assertJsonPath('data.refundOfId', null);
});

test('the link must be to one of the user\'s own expenses, same currency, not after the refund', function () {
    $someone = User::factory()->create();
    $theirAccount = Account::factory()->for($someone)->create(['currency' => 'NGN']);
    $theirs = Transaction::factory()->create(['user_id' => $someone->id, 'account_id' => $theirAccount->id, 'type' => 'expense', 'amount' => 100, 'currency' => 'NGN']);
    $income = Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'type' => 'income', 'amount' => 100, 'currency' => 'NGN']);
    $usd = Account::factory()->for($this->user)->create(['currency' => 'USD']);

    $this->postJson('/api/v1/transactions', linkedRefund(['refundOfId' => $theirs->id]))->assertUnprocessable()->assertJsonValidationErrors('refundOfId');
    $this->postJson('/api/v1/transactions', linkedRefund(['refundOfId' => $income->id]))->assertUnprocessable()->assertJsonValidationErrors('refundOfId');
    $this->postJson('/api/v1/transactions', linkedRefund(['accountId' => $usd->id]))->assertUnprocessable()->assertJsonValidationErrors('accountId');
    $this->postJson('/api/v1/transactions', linkedRefund(['date' => '2026-11-09']))->assertUnprocessable()->assertJsonValidationErrors('date');
    $this->postJson('/api/v1/transactions', linkedRefund(['type' => 'income']))->assertUnprocessable()->assertJsonValidationErrors('refundOfId');

    expect(Transaction::where('type', 'refund')->count())->toBe(0);
});

test('a refunded purchase must stay something its refunds can be refunds of', function () {
    $this->postJson('/api/v1/transactions', linkedRefund(['amount' => 40]))->assertCreated();
    $edit = fn (array $overrides) => $this->putJson("/api/v1/transactions/{$this->purchase}", [
        'accountId' => $this->account->id, 'categoryId' => $this->shopping->id, 'type' => 'expense',
        'amount' => 100, 'description' => 'Shoes', 'date' => '2026-11-10', ...$overrides,
    ]);
    $usd = Account::factory()->for($this->user)->create(['currency' => 'USD']);

    $edit(['amount' => 39])->assertUnprocessable()->assertJsonValidationErrors('amount');
    $edit(['type' => 'income', 'categoryId' => null])->assertUnprocessable()->assertJsonValidationErrors('type');
    $edit(['accountId' => $usd->id])->assertUnprocessable()->assertJsonValidationErrors('accountId');
    $edit(['date' => '2026-11-21'])->assertUnprocessable()->assertJsonValidationErrors('date');
    $edit(['amount' => 40, 'description' => 'Shoes (sale)'])->assertOk();
});

test('deleting the purchase keeps its refunds, unlinked', function () {
    $refund = $this->postJson('/api/v1/transactions', linkedRefund())->json('data.id');

    $this->deleteJson("/api/v1/transactions/{$this->purchase}")->assertOk();

    expect(Transaction::find($refund))->not->toBeNull()
        ->and(Transaction::find($refund)->refund_of_id)->toBeNull();
});

test('a refund of a split purchase must say which category it goes back to', function () {
    $food = Category::factory()->for($this->user)->create(['type' => 'expense']);
    $split = $this->postJson('/api/v1/transactions', [
        'accountId' => $this->account->id, 'type' => 'expense', 'amount' => 100, 'description' => 'Market', 'date' => '2026-11-10',
        'splits' => [['categoryId' => $food->id, 'amount' => 60], ['categoryId' => $this->shopping->id, 'amount' => 40]],
    ])->json('data.id');

    $this->postJson('/api/v1/transactions', linkedRefund(['refundOfId' => $split]))
        ->assertUnprocessable()->assertJsonValidationErrors('categoryId');
    $this->postJson('/api/v1/transactions', linkedRefund(['refundOfId' => $split, 'categoryId' => $food->id]))->assertCreated();
});

test('only refunds count as refunded, whatever else points at the purchase', function () {
    $this->postJson('/api/v1/transactions', linkedRefund(['amount' => 40]))->assertCreated();
    // A row changed behind the app's back (admin, old data): no longer a refund.
    Transaction::where('refund_of_id', $this->purchase)->update(['type' => 'income']);

    $this->getJson("/api/v1/transactions/{$this->purchase}")->assertJsonPath('data.refundedAmount', 0);
});
