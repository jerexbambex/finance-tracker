<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\StatementExtraction;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Statements\PageCounter;
use App\Services\Statements\PdfStatementExtractor;
use App\Services\Statements\PdfStatementImports;
use App\Services\Statements\StatementUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    Sanctum::actingAs($this->user);
});

function apiCsv(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('gtbank.csv', implode("\n", [
        'Date,Description,Amount,Category',
        '2026-11-03,Shoprite Lekki,-4500,Groceries',
        '2026-11-04,Salary,350000,Salary',
        'not a date,Broken row,12,',
    ]));
}

function apiUpload(UploadedFile $file): string
{
    return test()->post('/api/v1/statements', ['file' => $file], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['statementId', 'fileName', 'expiresAt']])
        ->json('data.statementId');
}

test('a CSV is previewed with its guessed mapping, then imported once', function () {
    $id = apiUpload(apiCsv());

    $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $this->account->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonPath('data.source', 'csv')
        ->assertJsonPath('data.settings.hasHeader', true)
        ->assertJsonPath('data.settings.mapping.date', 0)
        ->assertJsonPath('data.summary', ['total' => 3, 'valid' => 2, 'invalid' => 1, 'duplicates' => 0, 'billPayments' => 0])
        ->assertJsonPath('data.rows.0.description', 'Shoprite Lekki')
        ->assertJsonPath('data.rows.0.categorySource', 'file');

    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => $this->account->id])
        ->assertOk()
        ->assertJsonPath('data.imported', 2)
        ->assertJsonPath('data.errorCount', 1);

    expect($this->account->transactions()->count())->toBe(2)
        ->and($this->account->fresh()->balance)->toEqual(345500)
        ->and(Category::where('user_id', $this->user->id)->where('name', 'Groceries')->exists())->toBeTrue();

    // The upload is gone after a successful import.
    $this->postJson("/api/v1/statements/{$id}/preview")->assertNotFound();
});

test('importing the same statement again skips what is already there', function () {
    $this->postJson('/api/v1/statements/'.apiUpload(apiCsv()).'/import', ['accountId' => $this->account->id])->assertOk();

    $this->postJson('/api/v1/statements/'.apiUpload(apiCsv()).'/import', ['accountId' => $this->account->id])
        ->assertOk()
        ->assertJsonPath('data.imported', 0)
        ->assertJsonPath('data.skipped', 2);
});

test('a chosen mapping must name the required columns', function () {
    $id = apiUpload(apiCsv());

    $this->postJson("/api/v1/statements/{$id}/preview", ['mapping' => ['date' => 0, 'description' => null, 'amount' => 2]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mapping');

    $this->postJson("/api/v1/statements/{$id}/preview", ['mapping' => ['nonsense' => 1]])
        ->assertUnprocessable();
});

test('import needs one of the user\'s accounts', function () {
    $id = apiUpload(apiCsv());

    $this->postJson("/api/v1/statements/{$id}/import")->assertUnprocessable()->assertJsonValidationErrors('accountId');
    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => Account::factory()->create()->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('accountId');

    expect(Transaction::count())->toBe(0);
});

test('only supported files up to 7.5 MB can be uploaded', function () {
    $this->post('/api/v1/statements', ['file' => UploadedFile::fake()->create('photo.png', 10)], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
    $this->post('/api/v1/statements', ['file' => UploadedFile::fake()->create('statement.pdf', 7681)], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

test('another user\'s upload is not found', function () {
    $id = apiUpload(apiCsv());
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/statements/{$id}/preview")->assertNotFound();
    $this->deleteJson("/api/v1/statements/{$id}")->assertNotFound();
});

test('a PDF answers 202 while it is read on the queue', function () {
    Queue::fake();
    $pages = Mockery::mock(PageCounter::class);
    $pages->shouldReceive('count')->andReturn(2);
    app()->instance(PageCounter::class, $pages);
    $extractor = Mockery::mock(PdfStatementExtractor::class);
    $extractor->shouldReceive('countTokens')->andReturn(4000);
    app()->instance(PdfStatementExtractor::class, $extractor);

    $id = apiUpload(UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.7\nstatement\n%%EOF"));

    $this->postJson("/api/v1/statements/{$id}/preview")
        ->assertAccepted()
        ->assertJsonPath('data.status', 'processing');

    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => $this->account->id])
        ->assertAccepted()
        ->assertJsonPath('data.status', 'processing');
});

test('uploads are deleted after a day', function () {
    $id = apiUpload(apiCsv());
    $uploads = app(StatementUploads::class);

    $this->travel(25)->hours();
    touch(Storage::disk('local')->path(Storage::disk('local')->allFiles('statement-uploads')[0]), now()->subHours(25)->getTimestamp());

    expect($uploads->prune())->toBe(1)
        ->and($uploads->find($this->user, $id))->toBeNull();
});

test('a PDF offers its opening balance, which the import books on request', function () {
    $content = "%PDF-1.7\nscotia\n%%EOF";
    StatementExtraction::create([
        'user_id' => $this->user->id,
        'file_hash' => hash('sha256', $content),
        'content_hash' => PdfStatementImports::contentHash($content),
        'rows' => [PdfStatementExtractor::HEADERS, ['2026-10-13', 'Transfer out', '174.00', ''], ['2026-10-23', 'Payroll', '', '1659.31']],
        'reconciles' => true,
        'opening_balance' => 998.43,
        'currency' => 'NGN',
    ]);
    $id = apiUpload(UploadedFile::fake()->createWithContent('statement.pdf', $content));

    $this->postJson("/api/v1/statements/{$id}/preview")
        ->assertOk()
        ->assertJsonPath('data.openingBalance', ['amount' => 998.43, 'date' => '2026-10-12', 'canAdd' => null, 'accountBalance' => null, 'difference' => null]);

    $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $this->account->id])
        ->assertJsonPath('data.openingBalance.canAdd', true);

    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => $this->account->id, 'addOpeningBalance' => true])
        ->assertOk()
        ->assertJsonPath('data.imported', 2)
        ->assertJsonPath('data.openingBalance', 998.43);

    expect($this->account->transactions()->where('type', 'opening')->count())->toBe(1)
        ->and($this->account->fresh()->balance)->toEqual(2483.74);
});

test('another user cannot import into an account that is not theirs', function () {
    $other = Account::factory()->create();

    $this->postJson('/api/v1/statements/'.apiUpload(apiCsv()).'/import', ['accountId' => $other->id, 'addOpeningBalance' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('accountId');
});

test('a later statement is checked against the account balance, and the gap adjusted on request', function () {
    $this->account->transactions()->create(['user_id' => $this->user->id, 'type' => 'opening', 'amount' => 100, 'currency' => 'NGN', 'description' => 'Opening balance', 'transaction_date' => '2026-10-01']);
    $content = "%PDF-1.7\ndecember\n%%EOF";
    StatementExtraction::create([
        'user_id' => $this->user->id,
        'file_hash' => hash('sha256', $content),
        'content_hash' => PdfStatementImports::contentHash($content),
        'rows' => [PdfStatementExtractor::HEADERS, ['2026-11-12', 'Groceries', '20.00', '']],
        'reconciles' => true,
        'opening_balance' => 150.50,
        'currency' => 'NGN',
    ]);
    $id = apiUpload(UploadedFile::fake()->createWithContent('statement.pdf', $content));

    $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $this->account->id])
        ->assertOk()
        ->assertJsonPath('data.openingBalance.canAdd', false)
        ->assertJsonPath('data.openingBalance.accountBalance', 100)
        ->assertJsonPath('data.openingBalance.difference', 50.5);

    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => $this->account->id, 'adjustBalance' => true])
        ->assertOk()
        ->assertJsonPath('data.balanceAdjustment', 50.5);

    expect($this->account->fresh()->balance)->toEqual(130.50);
});

test('rows from before the opening balance can move it back', function () {
    $this->account->transactions()->create(['user_id' => $this->user->id, 'type' => 'opening', 'amount' => 500, 'currency' => 'NGN', 'description' => 'Opening balance', 'transaction_date' => '2026-12-09']);
    $csv = fn () => UploadedFile::fake()->createWithContent('bank.csv', "Date,Description,Amount\n2026-11-02,Coffee,-4.50\n");
    $id = apiUpload($csv());

    $this->postJson("/api/v1/statements/{$id}/preview", ['accountId' => $this->account->id])
        ->assertOk()
        ->assertJsonPath('data.openingShift', ['date' => '2026-12-09', 'amount' => 500, 'newDate' => '2026-11-01', 'newAmount' => 504.5, 'rows' => 1, 'matchesStatement' => null]);

    $this->postJson("/api/v1/statements/{$id}/import", ['accountId' => $this->account->id, 'moveOpening' => true])
        ->assertOk()
        ->assertJsonPath('data.openingMoved', ['date' => '2026-11-01', 'amount' => 504.5]);

    expect($this->account->fresh()->balance)->toEqual(500.0);
});
