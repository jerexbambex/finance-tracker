<?php

use App\Models\Account;
use App\Models\AiUsageRecord;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Receipts\ReceiptReader;
use App\Services\Receipts\UnreadableReceipt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('receipts');
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN', 'name' => 'GTBank']);
    $this->groceries = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Groceries', 'type' => 'expense']);
    Sanctum::actingAs($this->user);

    $this->reader = Mockery::mock(ReceiptReader::class);
    app()->instance(ReceiptReader::class, $this->reader);
});

function receiptRead(array $overrides = []): array
{
    return [
        'is_receipt' => true,
        'legible' => true,
        'merchant' => 'Shoprite Lekki',
        'date' => '2026-12-12',
        'items' => [['name' => 'Rice 5kg', 'amount' => 12000.0], ['name' => 'Milk 1L', 'amount' => 6450.5]],
        'subtotal' => 18450.5,
        'tax' => null,
        'tax_included' => false,
        'discount' => null,
        'tip' => null,
        'total' => 18450.5,
        'currency' => 'NGN',
        'payment_method' => 'card',
        'card_last4' => '4421',
        'is_refund' => false,
        'category' => 'Groceries',
        'adds_up' => true,
        'model' => 'claude-haiku-5-5',
        'input_tokens' => 1800,
        'output_tokens' => 300,
        'reads' => [['model' => 'claude-haiku-5-5', 'input_tokens' => 1800, 'output_tokens' => 300]],
        ...$overrides,
    ];
}

function scanReceipt(): TestResponse
{
    return test()->post('/api/v1/receipts/scan', ['receipt' => UploadedFile::fake()->image('receipt.jpg')], ['Accept' => 'application/json']);
}

test('a receipt is read into a draft with the user\'s category, and the scan is recorded', function () {
    $this->reader->shouldReceive('read')
        ->once()
        ->withArgs(fn ($file, array $categories, ?string $today, ?string $currency) => in_array('Groceries', $categories, true) && $currency === 'NGN' && $today !== null)
        ->andReturn(receiptRead());

    scanReceipt()
        ->assertOk()
        ->assertJsonPath('data.type', 'expense')
        ->assertJsonPath('data.description', 'Shoprite Lekki')
        ->assertJsonPath('data.categorySource', 'receipt')
        ->assertJsonPath('data.notes', 'Rice 5kg 12,000.00; Milk 1L 6,450.50 · Paid by card ••4421')
        ->assertJsonPath('data.items.0.name', 'Rice 5kg')
        ->assertJsonPath('data.paymentMethod', 'card')
        // Their only NGN account.
        ->assertJsonPath('data.accountId', $this->account->id)
        ->assertJsonPath('data.amount', 18450.5)
        ->assertJsonPath('data.currency', 'NGN')
        ->assertJsonPath('data.date', '2026-12-12')
        ->assertJsonPath('data.categoryId', $this->groceries->id)
        ->assertJsonPath('data.legible', true)
        ->assertJsonPath('data.matches', []);

    expect(AiUsageRecord::where('user_id', $this->user->id)->where('feature', AiUsageRecord::RECEIPT)->count())->toBe(1);
    // Nothing is saved until the user saves the draft.
    expect(Transaction::count())->toBe(0);
});

test('how the user filed this shop before beats the model\'s category', function () {
    $eatingOut = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Eating out', 'type' => 'expense']);
    Transaction::factory()->for($this->user)->for($this->account)->create([
        'type' => 'expense', 'description' => 'Shoprite Lekki', 'category_id' => $eatingOut->id, 'transaction_date' => '2026-10-01',
    ]);
    $this->reader->shouldReceive('read')->andReturn(receiptRead(['date' => '2026-12-01']));

    scanReceipt()
        ->assertOk()
        ->assertJsonPath('data.categoryId', $eatingOut->id)
        ->assertJsonPath('data.categorySource', 'history');
});

test('the account is picked from the card on the receipt, or the cash account for cash', function () {
    $card = Account::factory()->for($this->user)->create(['currency' => 'NGN', 'name' => 'Kuda •4421']);
    $cash = Account::factory()->for($this->user)->create(['currency' => 'NGN', 'name' => 'Wallet', 'type' => 'cash']);
    $this->reader->shouldReceive('read')->twice()->andReturn(
        receiptRead(),
        receiptRead(['payment_method' => 'cash', 'card_last4' => null]),
    );

    scanReceipt()->assertJsonPath('data.accountId', $card->id);
    scanReceipt()->assertJsonPath('data.accountId', $cash->id)->assertJsonPath('data.notes', 'Rice 5kg 12,000.00; Milk 1L 6,450.50 · Paid in cash');
});

test('a refund receipt drafts a refund, with no purchases offered as matches', function () {
    Transaction::factory()->for($this->user)->for($this->account)->create([
        'type' => 'expense', 'amount' => 18450.5, 'currency' => 'NGN', 'transaction_date' => '2026-12-12',
    ]);
    $this->reader->shouldReceive('read')->andReturn(receiptRead(['is_refund' => true]));

    scanReceipt()->assertOk()->assertJsonPath('data.type', 'refund')->assertJsonPath('data.matches', []);
});

test('items that don\'t add up to the total ask the user to check it', function () {
    $this->reader->shouldReceive('read')->andReturn(receiptRead(['adds_up' => false]));

    scanReceipt()->assertOk()->assertJsonPath('data.legible', false);
});

test('a re-read by the stronger model is costed as a second call', function () {
    $this->reader->shouldReceive('read')->andReturn(receiptRead(['reads' => [
        ['model' => 'claude-haiku-5-5', 'input_tokens' => 1800, 'output_tokens' => 300],
        ['model' => 'claude-sonnet-5-5', 'input_tokens' => 1800, 'output_tokens' => 400],
    ]]));

    scanReceipt()->assertOk();

    expect(AiUsageRecord::where('feature', AiUsageRecord::RECEIPT)->pluck('model')->sort()->values()->all())
        ->toBe(['claude-haiku-5-5', 'claude-sonnet-5-5'])
        ->and(AiUsageRecord::where('model', 'claude-sonnet-5-5')->value('extra_call'))->toBeTrue()
        ->and(AiUsageRecord::where('model', 'claude-haiku-5-5')->value('extra_call'))->toBeFalse();
});

test('a purchase already recorded with the same amount near the date is offered as a match', function () {
    $match = Transaction::factory()->for($this->user)->for($this->account)->create([
        'type' => 'expense', 'amount' => 18450.5, 'currency' => 'NGN', 'description' => 'POS SHOPRITE', 'transaction_date' => '2026-12-13',
    ]);
    // Same amount, too far from the receipt's date.
    Transaction::factory()->for($this->user)->for($this->account)->create([
        'type' => 'expense', 'amount' => 18450.5, 'currency' => 'NGN', 'transaction_date' => '2026-11-01',
    ]);
    // Someone else's purchase is never offered.
    $other = User::factory()->create();
    Transaction::factory()->for($other)->for(Account::factory()->for($other)->create(['currency' => 'NGN']))->create([
        'type' => 'expense', 'amount' => 18450.5, 'currency' => 'NGN', 'transaction_date' => '2026-12-12',
    ]);
    $this->reader->shouldReceive('read')->andReturn(receiptRead());

    scanReceipt()
        ->assertOk()
        ->assertJsonCount(1, 'data.matches')
        ->assertJsonPath('data.matches.0.id', $match->id)
        ->assertJsonPath('data.matches.0.accountName', 'GTBank')
        ->assertJsonPath('data.matches.0.hasReceipt', false);
});

test('a photo that isn\'t a receipt answers 422 but still counts', function () {
    $this->reader->shouldReceive('read')->andReturn(receiptRead(['is_receipt' => false, 'merchant' => null, 'total' => null]));

    scanReceipt()->assertStatus(422)->assertJsonValidationErrors('receipt');

    expect(AiUsageRecord::where('feature', AiUsageRecord::RECEIPT)->count())->toBe(1);
});

test('a read the model failed is charged, one that never reached it is not', function () {
    $this->reader->shouldReceive('read')->once()->andThrow(new UnreadableReceipt('Could not read.', ['model' => 'claude-haiku-5-5', 'input_tokens' => 1500, 'output_tokens' => 10]));
    scanReceipt()->assertStatus(422);

    $this->reader->shouldReceive('read')->once()->andThrow(new UnreadableReceipt('This image could not be opened.'));
    scanReceipt()->assertStatus(422);

    expect(AiUsageRecord::where('feature', AiUsageRecord::RECEIPT)->count())->toBe(1);
});

test('the plan\'s receipt scans are enforced and named, so the app can offer the plans', function () {
    Plan::where('slug', 'free')->update(['receipt_scans_per_month' => 1]);
    $this->reader->shouldReceive('read')->once()->andReturn(receiptRead());

    scanReceipt()->assertOk();
    scanReceipt()
        ->assertStatus(422)
        ->assertJsonPath('errors.plan.0', 'plan_receipts');

    $this->getJson('/api/v1/plan')
        ->assertOk()
        ->assertJsonPath('data.usage.receiptScans', ['used' => 1, 'limit' => 1]);
});

test('a scan the stronger model read again is still one of the plan\'s scans', function () {
    Plan::where('slug', 'free')->update(['receipt_scans_per_month' => 2]);
    $this->reader->shouldReceive('read')->once()->andReturn(receiptRead(['reads' => [
        ['model' => 'claude-haiku-5-5', 'input_tokens' => 1800, 'output_tokens' => 300],
        ['model' => 'claude-sonnet-5-5', 'input_tokens' => 1800, 'output_tokens' => 400],
    ]]));
    $this->reader->shouldReceive('read')->once()->andReturn(receiptRead());

    scanReceipt()->assertOk();
    $this->getJson('/api/v1/plan')->assertJsonPath('data.usage.receiptScans', ['used' => 1, 'limit' => 2]);

    scanReceipt()->assertOk();
    $this->getJson('/api/v1/plan')->assertJsonPath('data.usage.receiptScans', ['used' => 2, 'limit' => 2]);
    scanReceipt()->assertStatus(422)->assertJsonPath('errors.plan.0', 'plan_receipts');
});

test('the month\'s AI allowance stops scans', function () {
    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => 0]);
    $this->reader->shouldNotReceive('read');

    scanReceipt()->assertStatus(422)->assertJsonPath('errors.plan.0', 'plan_budget');
});

test('only receipts in the allowed formats are scanned', function () {
    $this->reader->shouldNotReceive('read');

    $this->post('/api/v1/receipts/scan', ['receipt' => UploadedFile::fake()->create('receipt.txt', 2, 'text/plain')], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('receipt');
});

test('a receipt can be attached to a recorded purchase', function () {
    $purchase = Transaction::factory()->for($this->user)->for($this->account)->create(['type' => 'expense', 'currency' => 'NGN']);

    $this->post("/api/v1/transactions/{$purchase->id}/receipt", ['receipt' => UploadedFile::fake()->image('shoprite.jpg')], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.id', $purchase->id)
        ->assertJsonPath('data.receipt.name', 'shoprite.jpg');

    expect($purchase->fresh()->getFirstMedia('receipts'))->not->toBeNull();
});

test('another user\'s transaction answers 404 when attaching', function () {
    $other = User::factory()->create();
    $theirs = Transaction::factory()->for($other)->for(Account::factory()->for($other)->create())->create(['type' => 'expense']);

    $this->post("/api/v1/transactions/{$theirs->id}/receipt", ['receipt' => UploadedFile::fake()->image('r.jpg')], ['Accept' => 'application/json'])
        ->assertNotFound();
});
