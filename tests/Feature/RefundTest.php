<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\SpendingInsights;
use Spatie\LaravelPdf\Facades\Pdf;

beforeEach(function () {
    $this->travelTo('2026-12-15 12:00:00');
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'USD']);
    $this->food = Category::factory()->for($this->user)->create(['name' => 'Food', 'type' => 'expense']);
    $this->salary = Category::factory()->for($this->user)->create(['name' => 'Salary', 'type' => 'income']);
});

function refundTxn(string $type, float $amount, string $date = '2026-12-05'): Transaction
{
    return Transaction::factory()->create([
        'user_id' => test()->user->id,
        'account_id' => test()->account->id,
        'category_id' => test()->food->id,
        'type' => $type,
        'amount' => $amount,
        'currency' => 'USD',
        'transaction_date' => $date,
    ]);
}

test('a refund is entered on the web form and adds to the balance', function () {
    $this->actingAs($this->user)->post('/transactions', [
        'account_id' => $this->account->id,
        'category_id' => $this->food->id,
        'type' => 'refund',
        'amount' => 40,
        'description' => 'Returned shoes',
        'transaction_date' => '2026-12-05',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->account->fresh()->balance)->toEqual(40.0)
        ->and(Transaction::where('type', 'refund')->count())->toBe(1);
});

test('the web form keeps a refund to a spending category, unsplit', function () {
    $base = [
        'account_id' => $this->account->id,
        'type' => 'refund',
        'amount' => 40,
        'description' => 'Returned shoes',
        'transaction_date' => '2026-12-05',
    ];

    $this->actingAs($this->user)->post('/transactions', [...$base, 'category_id' => $this->salary->id])
        ->assertSessionHasErrors('category_id');
    $this->actingAs($this->user)->post('/transactions', [...$base, 'category_id' => $this->food->id, 'splits' => [['category_id' => $this->food->id, 'amount' => 40]]])
        ->assertSessionHasErrors('splits');

    expect(Transaction::count())->toBe(0);
});

test('the dashboard takes refunds off spending and leaves income alone', function () {
    refundTxn('expense', 100);
    refundTxn('refund', 30);

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('expensesByCurrency.USD', 70)
            ->where('incomeByCurrency', [])
            ->where('categorySpending.0.amount', 70)
            ->where('monthlyTrend.5.expense.USD', 70)
            ->where('monthlyTrend.5.income', [])
        );
});

test('category totals and insights count refunds against spending', function () {
    refundTxn('expense', 100);
    refundTxn('refund', 30);

    $this->actingAs($this->user)->get('/categories')
        ->assertInertia(fn ($page) => $page
            ->where('expenseCategories', fn ($list) => collect($list)->firstWhere('name', 'Food')['month_totals'][0]['amount'] == 70)
        );

    $trend = collect(app(SpendingInsights::class)->for($this->user)['category_trends'])->firstWhere('category', 'Food');
    expect($trend['months'][2])->toEqual(70);
});

test('the statement export totals refunds as less spending, not income', function () {
    refundTxn('expense', 100);
    refundTxn('refund', 30);

    Pdf::fake();

    $this->actingAs($this->user)->get('/export/statement?date_from=2026-12-01&date_to=2026-12-31')->assertOk();

    Pdf::assertRespondedWithPdf(fn ($pdf) => $pdf->viewData['totals']['USD']['expense'] == 70
        && $pdf->viewData['totals']['USD']['income'] == 0);
});

test('web bulk delete reverses balances, and takes both legs of a transfer', function () {
    $savings = Account::factory()->for($this->user)->create(['currency' => 'USD']);
    $this->actingAs($this->user)->post('/transfers', [
        'from_account_id' => $this->account->id,
        'to_account_id' => $savings->id,
        'amount' => 50,
        'transfer_date' => '2026-12-05',
        'description' => 'Move',
    ])->assertSessionHasNoErrors();
    $refund = refundTxn('refund', 30);
    $outLeg = Transaction::where('type', 'transfer')->where('account_id', $this->account->id)->first();

    $this->actingAs($this->user)->post('/transactions/bulk-delete', ['ids' => [$outLeg->id, $refund->id]])->assertRedirect();

    expect(Transaction::count())->toBe(0)
        ->and($this->account->fresh()->balance)->toEqual(0.0)
        ->and($savings->fresh()->balance)->toEqual(0.0);
});

test('"Record refund" opens the form filled from the purchase, and saving goes back to it', function () {
    $purchase = refundTxn('expense', 100);
    refundTxn('refund', 30)->update(['refund_of_id' => $purchase->id]);

    $this->actingAs($this->user)->get("/transactions/create?refund_of={$purchase->id}")
        ->assertInertia(fn ($page) => $page
            ->where('refundOf.id', $purchase->id)
            ->where('refundOf.left', 70)
            ->where('refundOf.category_id', $this->food->id)
        );

    $this->actingAs($this->user)->post('/transactions', [
        'account_id' => $this->account->id, 'type' => 'refund', 'amount' => 70, 'description' => 'Rest back',
        'transaction_date' => '2026-12-06', 'refund_of_id' => $purchase->id,
    ])->assertRedirect(route('transactions.show', $purchase->id))->assertSessionHasNoErrors();

    $this->actingAs($this->user)->get("/transactions/{$purchase->id}")
        ->assertInertia(fn ($page) => $page->where('refunded', 100)->has('transaction.refunds', 2));
});

test('the web form reports an over-refund on the amount', function () {
    $purchase = refundTxn('expense', 100);

    $this->actingAs($this->user)->post('/transactions', [
        'account_id' => $this->account->id, 'type' => 'refund', 'amount' => 101, 'description' => 'Too much',
        'transaction_date' => '2026-12-06', 'refund_of_id' => $purchase->id,
    ])->assertSessionHasErrors('amount');
});

test('another user\'s purchase can\'t be opened as a refund', function () {
    $someone = User::factory()->create();
    $theirs = Transaction::factory()->create(['user_id' => $someone->id, 'account_id' => Account::factory()->for($someone)->create()->id, 'type' => 'expense']);

    $this->actingAs($this->user)->get("/transactions/create?refund_of={$theirs->id}")
        ->assertInertia(fn ($page) => $page->where('refundOf', null));
});

test('the list marks refunded purchases', function () {
    $purchase = refundTxn('expense', 100);
    refundTxn('refund', 100)->update(['refund_of_id' => $purchase->id]);

    $this->actingAs($this->user)->get('/transactions?type=expense')
        ->assertInertia(fn ($page) => $page->where('transactions.data.0.refunded_cents', fn ($v) => (int) $v === 10000));
});

test('a fully refunded purchase opens a plain form, not a refund that can\'t be saved', function () {
    $purchase = refundTxn('expense', 100);
    refundTxn('refund', 100)->update(['refund_of_id' => $purchase->id]);

    $this->actingAs($this->user)->get("/transactions/create?refund_of={$purchase->id}")
        ->assertInertia(fn ($page) => $page->where('refundOf', null));
});
