<?php

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\LaravelPdf\Facades\Pdf;

beforeEach(function () {
    $this->travelTo('2026-12-08 12:00:00');
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    $this->account = Account::factory()->for($this->user)->create(['name' => 'GTBank', 'currency' => 'NGN']);
    Sanctum::actingAs($this->user);
});

function apiReportTxn(array $attributes): Transaction
{
    return Transaction::factory()->for(test()->user)->for(test()->account)->create(['currency' => 'NGN', ...$attributes]);
}

test('the report has totals, spending and trends for the range', function () {
    apiReportTxn(['type' => 'expense', 'amount' => 4500, 'description' => 'Shoprite', 'transaction_date' => '2026-12-03']);
    apiReportTxn(['type' => 'income', 'amount' => 350000, 'description' => 'Salary', 'transaction_date' => '2026-12-01']);
    Transaction::factory()->create(['type' => 'expense', 'amount' => 999, 'transaction_date' => '2026-12-03']);

    $this->getJson('/api/v1/reports?startDate=2026-12-01&endDate=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.startDate', '2026-12-01')
        ->assertJsonPath('data.totalIncomeByCurrency.NGN', 350000)
        ->assertJsonPath('data.totalExpenseByCurrency.NGN', 4500)
        ->assertJsonPath('data.accountSpending.0.account', 'GTBank')
        ->assertJsonCount(12, 'data.monthlyTrends')
        ->assertJsonCount(12, 'data.yoyComparison');

    $this->getJson('/api/v1/reports?startDate=2026-12-31&endDate=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('endDate');
});

test('the report and statement download as PDFs', function () {
    apiReportTxn(['type' => 'expense', 'amount' => 4500, 'transaction_date' => '2026-12-03']);

    expect($this->get('/api/v1/reports/pdf')->assertOk()->headers->get('content-type'))->toContain('application/pdf');
    expect($this->get('/api/v1/exports/statement?dateFrom=2026-12-01&dateTo=2026-12-31')->assertOk()->headers->get('content-type'))->toContain('application/pdf');
});

test('the transactions CSV uses the list\'s filters and holds only the user\'s rows', function () {
    apiReportTxn(['type' => 'expense', 'amount' => 4500, 'description' => 'Shoprite', 'transaction_date' => '2026-12-03']);
    apiReportTxn(['type' => 'income', 'amount' => 350000, 'description' => 'Salary', 'transaction_date' => '2026-12-01']);
    Transaction::factory()->create(['type' => 'expense', 'description' => 'Not mine', 'transaction_date' => '2026-12-03']);

    $csv = $this->get('/api/v1/exports/transactions?type=expense')->assertOk()->streamedContent();

    expect($csv)->toContain('Shoprite')
        ->and($csv)->not->toContain('Salary')
        ->and($csv)->not->toContain('Not mine');
});

test('export filters are checked', function () {
    $this->getJson('/api/v1/exports/transactions?accountId='.Account::factory()->create()->id)
        ->assertUnprocessable()->assertJsonValidationErrors('accountId');
    $this->getJson('/api/v1/exports/statement?dateFrom=2026-12-31&dateTo=2026-12-01')
        ->assertUnprocessable()->assertJsonValidationErrors('dateTo');
});

test('all of the user\'s data downloads as JSON', function () {
    apiReportTxn(['type' => 'expense', 'amount' => 4500, 'description' => 'Shoprite', 'transaction_date' => '2026-12-03']);

    $json = json_decode($this->get('/api/v1/exports/all-data')->assertOk()->streamedContent(), true);

    expect($json['user']['email'])->toBe($this->user->email)
        ->and($json['accounts'])->toHaveCount(1)
        ->and($json['transactions'][0]['description'])->toBe('Shoprite');
});

test('exports sign opening balances and adjustments by their direction', function () {
    apiReportTxn(['type' => 'adjustment', 'transfer_direction' => 'out', 'amount' => 57.53, 'description' => 'Balance adjustment', 'transaction_date' => '2026-12-03']);
    apiReportTxn(['type' => 'opening', 'amount' => 1200, 'description' => 'Opening balance', 'transaction_date' => '2026-12-01']);

    $csv = $this->get('/api/v1/exports/transactions')->assertOk()->streamedContent();
    expect($csv)->toContain('Adjustment,GTBank,Uncategorized,"Balance adjustment",-57.53')
        ->and($csv)->toContain('Opening,GTBank,Uncategorized,"Opening balance","1,200.00"');

    Pdf::fake();
    $this->get('/api/v1/exports/statement?dateFrom=2026-12-01&dateTo=2026-12-31')->assertOk();
    Pdf::assertRespondedWithPdf(function ($pdf) {
        $html = view($pdf->viewName, $pdf->viewData)->render();

        return preg_match('/class="num neg">-[^<]*57\.53</', $html) === 1
            && preg_match('/class="num pos">\+[^<]*1,200\.00</', $html) === 1;
    });
});
