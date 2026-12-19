<?php

use App\Models\Account;
use App\Models\Plan;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Receipts\ReceiptReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('receipts');
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    $this->reader = Mockery::mock(ReceiptReader::class);
    app()->instance(ReceiptReader::class, $this->reader);
});

test('the add-transaction form gets a draft from a scanned receipt', function () {
    $this->reader->shouldReceive('read')->once()->andReturn([
        'is_receipt' => true, 'legible' => false, 'merchant' => 'Uber', 'date' => '2026-12-10', 'items' => [],
        'subtotal' => null, 'tax' => null, 'tax_included' => false, 'discount' => null, 'tip' => null, 'total' => null,
        'currency' => 'NGN', 'payment_method' => null, 'card_last4' => null, 'is_refund' => false, 'category' => null, 'adds_up' => null,
        'model' => 'claude-haiku-5-5', 'input_tokens' => 1500, 'output_tokens' => 200,
        'reads' => [['model' => 'claude-haiku-5-5', 'input_tokens' => 1500, 'output_tokens' => 200]],
    ]);

    $this->actingAs($this->user)
        ->post('/receipts/scan', ['receipt' => UploadedFile::fake()->image('uber.png')], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('draft.description', 'Uber')
        ->assertJsonPath('draft.amount', null)
        ->assertJsonPath('draft.legible', false);
});

test('the web form shows the plan limit', function () {
    Plan::where('slug', 'free')->update(['receipt_scans_per_month' => 0]);
    $this->reader->shouldNotReceive('read');

    $this->actingAs($this->user)
        ->post('/receipts/scan', ['receipt' => UploadedFile::fake()->image('r.png')], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('errors.plan.0', 'plan_receipts');
});

test('a receipt is attached to a matched purchase from the web', function () {
    $purchase = Transaction::factory()->for($this->user)->for($this->account)->create(['type' => 'expense']);

    $this->actingAs($this->user)
        ->post("/transactions/{$purchase->id}/receipt", ['receipt' => UploadedFile::fake()->image('r.jpg')])
        ->assertRedirect(route('transactions.show', $purchase));

    expect($purchase->fresh()->getFirstMedia('receipts')?->file_name)->toBe('r.jpg');
});

test('someone else\'s transaction can\'t take a receipt', function () {
    $other = User::factory()->create();
    $theirs = Transaction::factory()->for($other)->for(Account::factory()->for($other)->create())->create(['type' => 'expense']);

    $this->actingAs($this->user)
        ->post("/transactions/{$theirs->id}/receipt", ['receipt' => UploadedFile::fake()->image('r.jpg')])
        ->assertForbidden();
});

test('a plan card lists its receipt scans', function () {
    expect((new Plan(['receipt_scans_per_month' => 10]))->displayFeatures())->toContain('10 receipt scans a month')
        ->and((new Plan(['receipt_scans_per_month' => null]))->displayFeatures())->toContain('Unlimited receipt scans');
});
