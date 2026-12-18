<?php

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\BudgetExceededNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    $this->food = Category::factory()->for($this->user)->create(['name' => 'Food']);
    Sanctum::actingAs($this->user);
});

function apiTransactionPayload(array $overrides = []): array
{
    return [
        'accountId' => test()->account->id,
        'categoryId' => test()->food->id,
        'type' => 'expense',
        'amount' => 1500.25,
        'description' => 'Lunch',
        'date' => '2026-12-01',
        ...$overrides,
    ];
}

test('creating an expense lowers the balance and takes the account\'s currency', function () {
    $this->postJson('/api/v1/transactions', apiTransactionPayload(['tags' => ['work', 'work', 'eating out']]))
        ->assertCreated()
        ->assertJsonPath('data.amount', 1500.25)
        ->assertJsonPath('data.currency', 'NGN')
        ->assertJsonPath('data.date', '2026-12-01')
        ->assertJsonPath('data.category.name', 'Food')
        ->assertJsonPath('data.account.id', $this->account->id)
        ->assertJsonPath('data.tags', ['work', 'eating out'])
        ->assertJsonPath('data.receipt', null);

    expect($this->account->fresh()->balance)->toEqual(-1500.25);
});

test('accounts and categories must be the user\'s own (or system categories)', function () {
    $theirAccount = Account::factory()->create();
    $theirCategory = Category::factory()->create();

    $this->postJson('/api/v1/transactions', apiTransactionPayload(['accountId' => $theirAccount->id, 'categoryId' => $theirCategory->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['accountId', 'categoryId']);

    $this->postJson('/api/v1/transactions', apiTransactionPayload(['categoryId' => Category::factory()->global()->create()->id]))
        ->assertCreated();
});

test('splits are saved, and kept when an edit leaves them out', function () {
    $other = Category::factory()->for($this->user)->create();
    $id = $this->postJson('/api/v1/transactions', apiTransactionPayload([
        'amount' => 100,
        'splits' => [
            ['categoryId' => $this->food->id, 'amount' => 60],
            ['categoryId' => $other->id, 'amount' => 40, 'description' => 'Snacks'],
        ],
    ]))->assertCreated()->assertJsonCount(2, 'data.splits')->json('data.id');

    $this->putJson("/api/v1/transactions/{$id}", apiTransactionPayload(['amount' => 100, 'description' => 'Edited']))
        ->assertOk()
        ->assertJsonCount(2, 'data.splits');

    $this->putJson("/api/v1/transactions/{$id}", apiTransactionPayload(['amount' => 100, 'splits' => []]))
        ->assertOk()
        ->assertJsonCount(0, 'data.splits');
});

test('editing moves the money between accounts', function () {
    $second = Account::factory()->for($this->user)->create();
    $id = $this->postJson('/api/v1/transactions', apiTransactionPayload(['amount' => 200]))->json('data.id');

    $this->putJson("/api/v1/transactions/{$id}", apiTransactionPayload(['amount' => 50, 'accountId' => $second->id, 'type' => 'income']))
        ->assertOk()
        ->assertJsonPath('data.currency', 'USD');

    expect($this->account->fresh()->balance)->toEqual(0)
        ->and($second->fresh()->balance)->toEqual(50);
});

test('a receipt can be uploaded', function () {
    Storage::fake('public');
    Storage::fake('receipts');

    $this->post('/api/v1/transactions', apiTransactionPayload(['receipt' => UploadedFile::fake()->image('receipt.jpg')]))
        ->assertCreated()
        ->assertJsonPath('data.receipt.name', 'receipt.jpg')
        ->assertJsonPath('data.receipt.mimeType', 'image/jpeg');
});

test('going over a budget sends the alert, as on the web', function () {
    Notification::fake();
    $this->travelTo('2026-11-10 12:00:00');
    Budget::create([
        'user_id' => $this->user->id, 'category_id' => $this->food->id, 'amount' => 1000, 'currency' => 'NGN',
        'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 11, 'is_active' => true,
    ]);

    $this->postJson('/api/v1/transactions', apiTransactionPayload(['amount' => 1200, 'date' => '2026-11-05']))->assertCreated();

    Notification::assertSentTo($this->user, BudgetExceededNotification::class);
});

test('transfers can\'t be edited, and deleting one leg deletes both', function () {
    $savings = Account::factory()->for($this->user)->create();
    $group = (string) Str::uuid();
    $out = Transaction::factory()->for($this->user)->for($this->account)->create(['type' => 'transfer', 'transfer_group_id' => $group, 'transfer_direction' => 'out', 'amount' => 70]);
    Transaction::factory()->for($this->user)->for($savings)->create(['type' => 'transfer', 'transfer_group_id' => $group, 'transfer_direction' => 'in', 'amount' => 70]);

    $this->putJson("/api/v1/transactions/{$out->id}", apiTransactionPayload())
        ->assertForbidden()
        ->assertJsonPath('message', 'Transfers cannot be edited here.');

    $this->deleteJson("/api/v1/transactions/{$out->id}")->assertOk();

    expect(Transaction::where('transfer_group_id', $group)->count())->toBe(0)
        ->and($this->account->fresh()->balance)->toEqual(0)
        ->and($savings->fresh()->balance)->toEqual(0);
});

test('another user\'s transaction is not found', function () {
    $theirs = Transaction::factory()->create();

    $this->getJson("/api/v1/transactions/{$theirs->id}")->assertNotFound();
    $this->putJson("/api/v1/transactions/{$theirs->id}", apiTransactionPayload())->assertNotFound();
    $this->deleteJson("/api/v1/transactions/{$theirs->id}")->assertNotFound();
});

test('bulk delete removes only the user\'s own, and transfer pairs once', function () {
    $mine = Transaction::factory()->for($this->user)->for($this->account)->count(2)->create();
    $theirs = Transaction::factory()->create();
    $group = (string) Str::uuid();
    $legs = collect(['out', 'in'])->map(fn ($direction) => Transaction::factory()->for($this->user)->for($this->account)
        ->create(['type' => 'transfer', 'transfer_group_id' => $group, 'transfer_direction' => $direction, 'amount' => 5]));

    $this->postJson('/api/v1/transactions/bulk-delete', ['ids' => [...$mine->pluck('id'), $theirs->id, ...$legs->pluck('id')]])
        ->assertOk();

    expect($this->user->transactions()->count())->toBe(0)
        ->and($theirs->fresh())->not->toBeNull()
        ->and($this->account->fresh()->balance)->toEqual(0);
});

test('balance adjustments can\'t be edited, but can be deleted and listed by type', function () {
    $adjustment = Transaction::factory()->for($this->user)->for($this->account)->create(['type' => 'adjustment', 'transfer_direction' => 'out', 'amount' => 20, 'category_id' => null]);
    expect($this->account->fresh()->balance)->toEqual(-20.0);

    $this->putJson("/api/v1/transactions/{$adjustment->id}", apiTransactionPayload())->assertForbidden();

    $this->getJson('/api/v1/transactions?type=adjustment')
        ->assertOk()
        ->assertJsonPath('data.0.id', $adjustment->id)
        ->assertJsonPath('data.0.transferDirection', 'out');

    $this->deleteJson("/api/v1/transactions/{$adjustment->id}")->assertOk();
    expect($this->account->fresh()->balance)->toEqual(0.0);
});

test('opening balances can\'t be edited as income or spending', function () {
    $opening = Transaction::factory()->for($this->user)->for($this->account)->create(['type' => 'opening', 'transfer_direction' => 'out', 'amount' => 50, 'category_id' => null]);

    $this->putJson("/api/v1/transactions/{$opening->id}", apiTransactionPayload(['type' => 'income', 'amount' => 50, 'categoryId' => null]))
        ->assertForbidden();

    expect($opening->fresh()->type)->toBe('opening')
        ->and($this->account->fresh()->balance)->toEqual(-50.0);
});

test('search marks which transactions took money out', function () {
    Transaction::factory()->for($this->user)->for($this->account)->create(['type' => 'adjustment', 'transfer_direction' => 'out', 'amount' => 20, 'description' => 'Balance adjustment down']);
    Transaction::factory()->for($this->user)->for($this->account)->create(['type' => 'adjustment', 'amount' => 5, 'description' => 'Balance adjustment up']);

    $results = collect($this->getJson('/api/v1/search?q=Balance+adjustment')->assertOk()->json('data.transactions'))->pluck('outgoing', 'label');

    expect($results->all())->toEqual(['Balance adjustment down' => true, 'Balance adjustment up' => false]);
});
