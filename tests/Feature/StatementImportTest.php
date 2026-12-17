<?php

use App\Jobs\ExtractPdfStatement;
use App\Models\Account;
use App\Models\Category;
use App\Models\Plan;
use App\Models\StatementExtraction;
use App\Models\Transaction;
use App\Services\CsvTransactionParser;
use App\Services\Statements\PdfStatementExtractor;
use App\Services\Statements\PdfStatementImports;
use App\Services\Statements\Qpdf;
use App\Services\Statements\UnreadableStatement;
use Dompdf\Dompdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Uploaded PDFs are written to the local disk; keep test runs from leaving them behind.
beforeEach(function () {
    Storage::fake('local');
    fakeExtractor();
    // Plan limits are tested in PlanLimitsTest; here they'd only get in the way.
    Plan::query()->update(['pdf_reads_per_month' => null, 'max_pages_per_statement' => null, 'monthly_ai_budget_cents' => null]);
});

/**
 * The extractor with its free token count stubbed; tests add expectations
 * for extract() where a read should happen.
 */
function fakeExtractor(): MockInterface
{
    $mock = Mockery::mock(PdfStatementExtractor::class);
    $mock->shouldReceive('countTokens')->andReturn(null)->byDefault();
    app()->instance(PdfStatementExtractor::class, $mock);

    return $mock;
}

function statementAccount(): Account
{
    return Account::factory()->create(['currency' => 'NGN', 'balance' => 0]);
}

function fakePdf(string $body = 'statement'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.7\n{$body}\n%%EOF");
}

/**
 * @param  list<list<mixed>>  $rows
 */
function xlsxUpload(array $rows, ?callable $format = null): UploadedFile
{
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
    if ($format) {
        $format($book->getActiveSheet());
    }
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'statement.xlsx', null, null, true);
}

const PREAMBLE = "ACCESS BANK PLC\nAccount Name,ADA OKAFOR\nAccount Number,0123456789\nPeriod,01/10/2026 - 31/10/2026\nOpening Balance,\"100,000.00\"\n\n";

// ── Header row behind a bank's preamble ─────────────────────────────────────

test('finds the table header below the bank preamble', function () {
    $parser = new CsvTransactionParser;
    $file = UploadedFile::fake()->createWithContent('s.csv', PREAMBLE
        ."Trans Date,Value Date,Narration,Debit,Credit,Balance\n25/10/2026,25/10/2026,POS Shoprite,4500,,95500\n");
    $rows = $parser->read($file->getRealPath());

    expect($parser->locateHeader($rows))->toBe(5);
});

test('a file that starts with its header or with data keeps its first row', function (array $rows) {
    expect((new CsvTransactionParser)->locateHeader($rows))->toBe(0);
})->with([
    'header first' => [[['Date', 'Description', 'Amount'], ['2026-10-01', 'Coffee', '-3']]],
    'no header' => [[['2026-10-01', 'Coffee', '-3'], ['2026-10-02', 'Tea', '-2']]],
]);

test('imports a CSV whose table starts below the preamble, with real line numbers', function () {
    $account = statementAccount();
    $csv = PREAMBLE."Trans Date,Narration,Debit,Credit,Balance\n"
        ."25/10/2026,POS Shoprite,\"4,500.00\",,95500\n"
        ."not a date,Broken,1,,0\n";

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => UploadedFile::fake()->createWithContent('s.csv', $csv), 'account_id' => $account->id])
        ->assertOk()
        ->assertJsonPath('source', 'csv')
        ->assertJsonPath('columns', ['Trans Date', 'Narration', 'Debit', 'Credit', 'Balance'])
        ->assertJsonPath('rows.0.description', 'POS Shoprite')
        ->assertJsonPath('rows.1.ok', false)
        // 5 preamble rows (the blank line isn't counted), header on 6, data from 7.
        ->assertJsonPath('rows.1.line', 8);
});

// ── Excel ───────────────────────────────────────────────────────────────────

test('imports an Excel statement, reading real date cells without guessing day order', function () {
    $account = statementAccount();
    $file = xlsxUpload([
        ['GTBank Statement'],
        ['Account', '0123456789'],
        [],
        ['Trans. Date', 'Remarks', 'Debits', 'Credits', 'Balance'],
        [Date::PHPToExcel(new DateTime('2026-10-03')), 'POS Shoprite Lekki', 4500.5, null, 95499.5],
        [Date::PHPToExcel(new DateTime('2026-10-04')), 'Salary October', null, 250000, 345499.5],
    ], fn ($sheet) => $sheet->getStyle('A5:A6')->getNumberFormat()->setFormatCode('dd/mm/yyyy'));

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $file, 'account_id' => $account->id])
        ->assertRedirect(route('import.index'))
        ->assertSessionHas('success');

    $rows = Transaction::where('account_id', $account->id)->orderBy('transaction_date')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->transaction_date->toDateString())->toBe('2026-10-03')
        ->and($rows[0]->type)->toBe('expense')
        ->and($rows[0]->amount)->toEqual(4500.5)
        ->and($rows[1]->type)->toBe('income')
        ->and($rows[1]->amount)->toEqual(250000);
});

test('rejects a file that claims to be Excel but is not', function () {
    $account = statementAccount();

    $this->actingAs($account->user)
        ->post(route('import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('statement.xlsx', 'definitely not a spreadsheet'),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

test('rejects unsupported file types', function () {
    $account = statementAccount();

    $this->actingAs($account->user)
        ->post(route('import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('statement.docx', 'x'),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

// ── PDF ─────────────────────────────────────────────────────────────────────

function mockExtractor(array $transactions, ?bool $reconciles = true, int $times = 1): void
{
    $rows = [PdfStatementExtractor::HEADERS, ...$transactions];
    fakeExtractor()
        ->shouldReceive('extract')->times($times)
        ->andReturn(['rows' => $rows, 'reconciles' => $reconciles, 'currency' => 'NGN']);
}

test('a PDF is read on the queue, then previewed and imported like any statement', function () {
    $account = statementAccount();
    mockExtractor([
        ['2026-10-03', 'POS Shoprite Lekki', '4500.00', ''],
        ['2026-10-04', 'Salary October', '', '250000.00'],
    ]);
    $pdf = fakePdf();
    $preview = fn () => $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id]);

    // First upload starts the job (sync in tests) and reports it as running.
    $preview()->assertStatus(202)->assertJsonPath('status', 'processing');

    // The same file again gets the cached rows: Claude is called once in total.
    $preview()->assertOk()
        ->assertJsonPath('source', 'pdf')
        ->assertJsonPath('reconciles', true)
        ->assertJsonPath('statement_currency', 'NGN')
        ->assertJsonPath('settings.mapping.debit', 2)
        ->assertJsonPath('settings.mapping.credit', 3)
        ->assertJsonPath('settings.date_order', 'ymd')
        ->assertJsonPath('summary.valid', 2);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertSessionHas('success');

    expect(Transaction::where('account_id', $account->id)->count())->toBe(2)
        // The uploaded PDF is deleted once it has been read.
        ->and(Storage::disk('local')->allFiles('statement-imports'))->toBe([]);
});

test('importing a PDF that is still being read asks the user to wait', function () {
    Queue::fake();
    $account = statementAccount();

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => fakePdf(), 'account_id' => $account->id])
        ->assertSessionHasErrors('file');

    Queue::assertPushed(ExtractPdfStatement::class, 1);
    expect(Transaction::count())->toBe(0);
});

test('two quick previews of a new PDF start only one read', function () {
    Queue::fake();
    $account = statementAccount();
    $pdf = fakePdf();

    foreach (range(1, 3) as $_) {
        $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf])->assertStatus(202);
    }

    Queue::assertPushed(ExtractPdfStatement::class, 1);
});

test('a PDF Claude cannot read shows its error, and a retry later reads it again', function () {
    $account = statementAccount();
    fakeExtractor()
        ->shouldReceive('extract')->once()
        ->andThrow(new UnreadableStatement('No transactions were found in this PDF. Is it a bank statement?'));
    $pdf = fakePdf();

    $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf])->assertStatus(202);
    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file.0', 'No transactions were found in this PDF. Is it a bank statement?');

    // Without asking, the failure is shown again rather than paying for another read...
    Queue::fake();
    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf], ['Accept' => 'application/json'])
        ->assertUnprocessable();
    Queue::assertNothingPushed();

    // ..."Try again" reads it afresh straight away...
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf, 'retry' => true])->assertStatus(202);
    Queue::assertPushed(ExtractPdfStatement::class, 1);
});

test('a failed PDF read is forgotten after a few minutes', function () {
    $account = statementAccount();
    fakeExtractor()
        ->shouldReceive('extract')->once()
        ->andThrow(new UnreadableStatement('No transactions were found in this PDF. Is it a bank statement?'));
    $pdf = fakePdf();
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf])->assertStatus(202);

    $this->travel(6)->minutes();
    Queue::fake();
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf])->assertStatus(202);
    Queue::assertPushed(ExtractPdfStatement::class, 1);
});

test('PDF results are kept per user', function () {
    $first = statementAccount();
    $second = statementAccount();
    mockExtractor([['2026-10-03', 'POS Shoprite', '4500.00', '']], times: 2);
    $pdf = fakePdf();

    $this->actingAs($first->user)->post(route('import.preview'), ['file' => $pdf])->assertStatus(202);
    // Another user uploading the identical file doesn't see the first user's result.
    $this->actingAs($second->user)->post(route('import.preview'), ['file' => $pdf])->assertStatus(202);
});

test('limits how many new PDFs a user can have read per day', function () {
    Queue::fake();
    $account = statementAccount();
    RateLimiter::increment("statement-pdf:{$account->user->id}", 86400, PdfStatementImports::DAILY_LIMIT);

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => fakePdf()], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    Queue::assertNothingPushed();
});

test('a file named .pdf that is not a PDF is rejected without calling Claude', function () {
    Queue::fake();
    $account = statementAccount();

    $this->actingAs($account->user)
        ->post(route('import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('statement.pdf', 'Date,Description,Amount'),
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file.0', 'This file is not a PDF.');

    Queue::assertNothingPushed();
});

test('a password-protected PDF asks for its password when it cannot be opened', function () {
    Queue::fake();
    $account = statementAccount();

    $response = $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => fakePdf('trailer << /Encrypt 5 0 R >>')], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    // With qpdf installed the page asks for the password; without it, the user is told to save an unprotected copy.
    expect($response->json('errors.password.0'))->toBeIn(['password_required', null]);
    Queue::assertNothingPushed();
});

test('a password-protected PDF is read once its password is given', function () {
    Queue::fake();
    $account = statementAccount();
    $dompdf = new Dompdf;
    $dompdf->loadHtml('<p>Statement</p>');
    $dompdf->render();
    $dompdf->getCanvas()->get_cpdf()->setEncryption('1234', 'owner');
    $pdf = $dompdf->output();
    $preview = fn (string $password) => $this->actingAs($account->user)->post(
        route('import.preview'),
        ['file' => UploadedFile::fake()->createWithContent('statement.pdf', $pdf), 'password' => $password],
        ['Accept' => 'application/json'],
    );

    $preview('0000')->assertUnprocessable()->assertJsonPath('errors.password.0', 'password_incorrect');
    Queue::assertNothingPushed();

    $preview('1234')->assertStatus(202);
    Queue::assertPushed(ExtractPdfStatement::class, fn ($job) => ! str_contains(Storage::disk('local')->get($job->path), '/Encrypt'));
})->skip(fn () => Qpdf::find() === null, 'qpdf is not installed');

// ── The extractor's output ──────────────────────────────────────────────────

test('extracted PDF rows parse as the fixed Date / Description / Money out / Money in table', function () {
    $parser = new CsvTransactionParser;
    $rows = [PdfStatementExtractor::HEADERS, ['2026-10-03', 'Airtime MTN', '1000.00', '']];
    $guess = $parser->guess($rows);

    expect($guess['mapping'])->toMatchArray(['date' => 0, 'description' => 1, 'debit' => 2, 'credit' => 3, 'amount' => null])
        ->and($parser->parseRow($rows[1], $guess['mapping'], $guess['date_order']))
        ->toMatchArray(['ok' => true, 'date' => '2026-10-03', 'amount' => 1000.0, 'type' => 'expense']);
});

// ── Paying for each statement once ──────────────────────────────────────────

function pdfWithMetadata(string $created, string $id): UploadedFile
{
    $body = "%PDF-1.4\n1 0 obj << /Producer (Bank) /CreationDate (D:{$created}) >> endobj\n"
        ."2 0 obj << /Length 20 >> stream\nBT (Statement) Tj ET\nendstream endobj\n"
        ."xref\n0 3\n0000000000 65535 f \n0000000009 00000 n \ntrailer << /ID [<{$id}> <{$id}>] >>\nstartxref\n123\n%%EOF";

    return UploadedFile::fake()->createWithContent('statement.pdf', $body);
}

test('the same statement downloaded again is not read twice', function () {
    $account = statementAccount();
    mockExtractor([['2026-10-03', 'POS Shoprite', '4500.00', '']]);

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => pdfWithMetadata('20261207100029', 'AAAA1111')])
        ->assertStatus(202);

    // A fresh download: new timestamps and document id, same statement.
    Queue::fake();
    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => pdfWithMetadata('20261208153000', 'BBBB2222')])
        ->assertOk()
        ->assertJsonPath('summary.valid', 1);
    Queue::assertNothingPushed();
});

test('a different statement is read even when it looks alike', function () {
    $account = statementAccount();
    mockExtractor([['2026-10-03', 'POS Shoprite', '4500.00', '']]);
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => fakePdf('October')])->assertStatus(202);

    Queue::fake();
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => fakePdf('November')])->assertStatus(202);
    Queue::assertPushed(ExtractPdfStatement::class, 1);
});

test('stored reads are encrypted, record their token usage and expire after the retention period', function () {
    $account = statementAccount();
    fakeExtractor()->shouldReceive('extract')->once()->andReturn([
        'rows' => [PdfStatementExtractor::HEADERS, ['2026-10-03', 'POS Shoprite', '4500.00', '', '']],
        'reconciles' => null, 'currency' => 'NGN', 'model' => 'claude-opus-5-5', 'input_tokens' => 4200, 'output_tokens' => 900,
    ]);
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => fakePdf()])->assertStatus(202);

    $stored = StatementExtraction::sole();
    expect($stored->input_tokens)->toBe(4200)
        ->and($stored->output_tokens)->toBe(900)
        ->and(DB::table('statement_extractions')->value('rows'))->not->toContain('Shoprite');

    $this->travel(StatementExtraction::RETENTION_DAYS + 1)->days();
    $this->artisan('model:prune', ['--model' => [StatementExtraction::class]]);
    expect(StatementExtraction::count())->toBe(0);
});

// ── Category suggestions ────────────────────────────────────────────────────

test('the PDF read is given the user\'s active categories to choose from', function () {
    $account = statementAccount();
    Category::create(['user_id' => $account->user_id, 'name' => 'Side Hustle', 'type' => 'income', 'is_active' => true]);
    Category::create(['user_id' => $account->user_id, 'name' => 'Old Stuff', 'type' => 'expense', 'is_active' => false]);

    fakeExtractor()->shouldReceive('extract')->once()
        ->withArgs(fn ($pdf, $categories) => in_array('Side Hustle', $categories['income'], true)
            && ! in_array('Old Stuff', $categories['expense'], true))
        ->andReturn(['rows' => [PdfStatementExtractor::HEADERS, ['2026-10-03', 'X', '1.00', '', '']], 'reconciles' => null, 'currency' => null]);

    $this->actingAs($account->user)->post(route('import.preview'), ['file' => fakePdf()])->assertStatus(202);
});

test('a PDF row uses the read\'s category, but the user\'s own history comes first', function () {
    $account = statementAccount();
    $food = Category::create(['user_id' => null, 'name' => 'Food & Dining', 'type' => 'expense', 'is_active' => true]);
    $transport = Category::create(['user_id' => null, 'name' => 'Transportation', 'type' => 'expense', 'is_active' => true]);
    $mine = Category::create(['user_id' => $account->user_id, 'name' => 'Lunch', 'type' => 'expense', 'is_active' => true]);
    Transaction::factory()->create([
        'user_id' => $account->user_id, 'account_id' => $account->id, 'category_id' => $mine->id,
        'type' => 'expense', 'description' => 'Mama Put Ikeja', 'transaction_date' => '2026-09-01',
    ]);
    mockExtractor([
        ['2026-10-03', 'Bolt ride', '2500.00', '', 'Transportation'],
        ['2026-10-04', 'Mama Put Ikeja', '1500.00', '', 'Food & Dining'],
        ['2026-10-05', 'Something odd', '100.00', '', 'Made Up Category'],
    ]);
    $pdf = fakePdf();
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])->assertStatus(202);

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertOk()
        ->assertJsonPath('rows.0.category', 'Transportation')
        ->assertJsonPath('rows.0.category_source', 'statement')
        ->assertJsonPath('rows.1.category', 'Lunch')
        ->assertJsonPath('rows.1.category_source', 'history')
        ->assertJsonPath('rows.2.category', null);

    $this->actingAs($account->user)->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id]);

    $byDescription = Transaction::where('account_id', $account->id)->pluck('category_id', 'description');
    expect($byDescription['Bolt ride'])->toBe($transport->id)
        ->and(Transaction::where('description', 'Mama Put Ikeja')->latest('transaction_date')->value('category_id'))->toBe($mine->id)
        ->and($byDescription['Something odd'])->toBeNull()
        // A suggestion never creates a category.
        ->and(Category::where('name', 'Made Up Category')->exists())->toBeFalse()
        ->and($food->exists)->toBeTrue();
});

test('a first CSV import gets categories from well-known words', function () {
    $account = statementAccount();
    $transport = Category::create(['user_id' => null, 'name' => 'Transportation', 'type' => 'expense', 'is_active' => true]);
    $salary = Category::create(['user_id' => null, 'name' => 'Salary', 'type' => 'income', 'is_active' => true]);
    $csv = "Date,Description,Amount\n2026-10-01,UBER *TRIP 8821,-3500\n2026-10-02,ACME LTD SALARY OCT,250000\n2026-10-03,Taxidermy shop,-10\n";

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => UploadedFile::fake()->createWithContent('s.csv', $csv)])
        ->assertJsonPath('rows.0.category', 'Transportation')
        ->assertJsonPath('rows.0.category_source', 'keyword')
        ->assertJsonPath('rows.2.category', null); // whole words only: "taxidermy" isn't "taxi"

    $this->actingAs($account->user)->post(route('import.transactions'), [
        'file' => UploadedFile::fake()->createWithContent('s.csv', $csv), 'account_id' => $account->id,
    ]);
    $byDescription = Transaction::where('account_id', $account->id)->pluck('category_id', 'description');
    expect($byDescription['UBER *TRIP 8821'])->toBe($transport->id)
        ->and($byDescription['ACME LTD SALARY OCT'])->toBe($salary->id)
        ->and($byDescription['Taxidermy shop'])->toBeNull();
});

// ── Opening balance ─────────────────────────────────────────────────────────

/** A PDF already read, with the opening balance the statement printed. */
function storedPdf(Account $account, ?float $openingBalance, array $transactions, string $body = 'statement'): UploadedFile
{
    $pdf = fakePdf($body);
    $content = (string) file_get_contents($pdf->getRealPath());
    StatementExtraction::create([
        'user_id' => $account->user_id,
        'file_hash' => hash('sha256', $content),
        'content_hash' => PdfStatementImports::contentHash($content),
        'rows' => [PdfStatementExtractor::HEADERS, ...$transactions],
        'reconciles' => true,
        'opening_balance' => $openingBalance,
        'currency' => 'NGN',
    ]);

    return $pdf;
}

function openingRows(): array
{
    return [
        ['2026-10-13', 'Transfer out', '174.00', ''],
        ['2026-10-23', 'Payroll', '', '1659.31'],
    ];
}

test('a PDF import can start an empty account from the statement opening balance', function () {
    $account = statementAccount();
    $pdf = storedPdf($account, 998.43, openingRows());

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertOk()
        ->assertJsonPath('opening_balance', ['amount' => 998.43, 'date' => '2026-10-12', 'can_add' => true, 'account_balance' => null, 'difference' => null]);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id, 'add_opening_balance' => true])
        ->assertSessionHas('success', 'Imported 2 transactions and the opening balance');

    $opening = Transaction::where('account_id', $account->id)->where('type', 'opening')->sole();
    expect($opening->amount)->toEqual(998.43)
        ->and(substr((string) $opening->transaction_date, 0, 10))->toBe('2026-10-12')
        // 998.43 - 174.00 + 1659.31
        ->and($account->fresh()->balance)->toEqual(2483.74);
});

test('the opening balance is left out unless asked for', function () {
    $account = statementAccount();

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => storedPdf($account, 998.43, openingRows()), 'account_id' => $account->id]);

    expect(Transaction::where('account_id', $account->id)->where('type', 'opening')->exists())->toBeFalse()
        ->and($account->fresh()->balance)->toEqual(1485.31);
});

test('an account whose rows were already imported can still get its opening balance, once', function () {
    $account = statementAccount();
    $pdf = storedPdf($account, 998.43, openingRows());
    $import = fn () => $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id, 'add_opening_balance' => true]);

    $this->actingAs($account->user)->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id]);
    $import()->assertSessionHas('success', 'Imported 0 transactions and the opening balance, skipped 2 already imported');
    $import();

    expect(Transaction::where('account_id', $account->id)->where('type', 'opening')->count())->toBe(1)
        ->and($account->fresh()->balance)->toEqual(2483.74);
});

test('the opening balance is not offered when the account already has history or is a card', function (string $setup) {
    $account = statementAccount();
    match ($setup) {
        'earlier' => Transaction::factory()->for($account)->create(['user_id' => $account->user_id, 'type' => 'income', 'amount' => 50, 'transaction_date' => '2026-09-30']),
        'opening' => Transaction::factory()->for($account)->create(['user_id' => $account->user_id, 'type' => 'opening', 'amount' => 50, 'transaction_date' => '2026-11-30']),
        'currency' => $account->update(['currency' => 'CAD']),
        'card' => $account->update(['type' => 'credit_card']),
    };
    $pdf = storedPdf($account, 998.43, openingRows());

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertJsonPath('opening_balance.can_add', false);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id, 'add_opening_balance' => true]);

    expect(Transaction::where('account_id', $account->id)->where('type', 'opening')->count())->toBe($setup === 'opening' ? 1 : 0);
})->with(['earlier', 'opening', 'card', 'currency']);

test('an account opened later with a starting balance shows no gap for an older statement', function () {
    // Created today with its current balance: the statement's opening is not missing from it.
    $account = statementAccount();
    Transaction::factory()->for($account)->create(['user_id' => $account->user_id, 'type' => 'opening', 'amount' => 2483.74, 'transaction_date' => '2026-12-09']);
    $pdf = storedPdf($account, 998.43, openingRows());

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertJsonPath('opening_balance.can_add', false)
        ->assertJsonPath('opening_balance.account_balance', null)
        ->assertJsonPath('opening_balance.difference', null);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id, 'adjust_balance' => true, 'add_opening_balance' => true]);

    expect(Transaction::where('account_id', $account->id)->where('description', 'Balance adjustment')->exists())->toBeFalse()
        ->and(Transaction::where('account_id', $account->id)->where('type', 'opening')->count())->toBe(1);
});

test('no opening balance is offered when the statement prints none', function () {
    $account = statementAccount();

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => storedPdf($account, null, openingRows()), 'account_id' => $account->id])
        ->assertJsonPath('opening_balance', null);
});

// ── Balance check ───────────────────────────────────────────────────────────

/** An account holding November's statement, opening balance included. */
function accountWithNovember(): Account
{
    $account = statementAccount();
    test()->actingAs($account->user)->post(route('import.transactions'), [
        'file' => storedPdf($account, 998.43, openingRows(), 'november'),
        'account_id' => $account->id,
        'add_opening_balance' => true,
    ]);

    return $account->fresh();
}

function decemberRows(): array
{
    return [['2026-11-12', 'Groceries', '83.74', '']];
}

test('the next statement is checked against the account balance and matches', function () {
    $account = accountWithNovember();

    // December opens at November's close: 998.43 - 174.00 + 1659.31.
    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => storedPdf($account, 2483.74, decemberRows(), 'december'), 'account_id' => $account->id])
        ->assertJsonPath('opening_balance', ['amount' => 2483.74, 'date' => '2026-11-11', 'can_add' => false, 'account_balance' => 2483.74, 'difference' => 0]);
});

test('a gap between the account and the statement is shown, and adjusted on request, once', function (float $printed, ?string $direction) {
    $account = accountWithNovember();
    $pdf = storedPdf($account, $printed, decemberRows(), 'december');
    $import = fn (bool $adjust) => $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id, 'adjust_balance' => $adjust]);

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertJsonPath('opening_balance.account_balance', 2483.74)
        ->assertJsonPath('opening_balance.difference', round($printed - 2483.74, 2));

    $import(true)->assertSessionHas('success', 'Imported 1 transaction and a balance adjustment');

    $adjustment = Transaction::where('account_id', $account->id)->where('description', 'Balance adjustment')->sole();
    expect($adjustment->type)->toBe('adjustment')
        ->and($adjustment->transfer_direction)->toBe($direction)
        ->and($adjustment->amount)->toEqual(abs(round($printed - 2483.74, 2)))
        ->and($adjustment->category_id)->toBeNull()
        ->and(substr((string) $adjustment->transaction_date, 0, 10))->toBe('2026-11-11')
        // The account now follows the statement: its opening, less December's groceries.
        ->and($account->fresh()->balance)->toEqual(round($printed - 83.74, 2));

    // Previewed again, the gap is gone, so importing again adds nothing.
    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertJsonPath('opening_balance.difference', 0);
    $import(true);
    expect(Transaction::where('account_id', $account->id)->where('description', 'Balance adjustment')->count())->toBe(1);
})->with([
    'statement higher' => [2541.27, null],
    'statement lower' => [2400.00, 'out'],
]);

test('a gap is left alone unless the adjustment is asked for', function () {
    $account = accountWithNovember();

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => storedPdf($account, 2541.27, decemberRows(), 'december'), 'account_id' => $account->id]);

    expect(Transaction::where('account_id', $account->id)->where('description', 'Balance adjustment')->exists())->toBeFalse()
        ->and($account->fresh()->balance)->toEqual(2400.00);
});

test('an overdrawn statement can start an empty account below zero', function () {
    $account = statementAccount();

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf = storedPdf($account, -250.00, openingRows()), 'account_id' => $account->id])
        ->assertJsonPath('opening_balance.can_add', true);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id, 'add_opening_balance' => true]);

    $opening = Transaction::where('account_id', $account->id)->where('type', 'opening')->sole();
    expect($opening->amount)->toEqual(250.00)
        ->and($opening->transfer_direction)->toBe('out')
        // -250.00 - 174.00 + 1659.31
        ->and($account->fresh()->balance)->toEqual(1235.31)
        ->and($account->fresh()->balanceBefore('2026-10-13'))->toEqual(-250.00);
});

test('balance adjustments stay out of income and spending', function () {
    $account = accountWithNovember();
    $this->actingAs($account->user)->post(route('import.transactions'), [
        'file' => storedPdf($account, 2541.27, decemberRows(), 'december'),
        'account_id' => $account->id,
        'adjust_balance' => true,
    ]);

    $income = $account->user->transactions()->where('type', 'income')->sum('amount') / 100;
    expect($income)->toEqual(1659.31)
        ->and($account->moneyInOut('2026-11-01', '2026-11-30'))->toEqual(['in' => 57.53, 'out' => 83.74]);
});

// ── Opening balance dated after the rows ───────────────────────────────────

/** Opened on Dec 9 with the balance it had that day. */
function accountOpenedLater(float $balance = 2483.74): Account
{
    $account = statementAccount();
    $account->transactions()->create(['user_id' => $account->user_id, 'type' => 'opening', 'amount' => $balance, 'currency' => 'NGN', 'description' => 'Opening balance', 'transaction_date' => '2026-12-09']);

    return $account->fresh();
}

test('rows from before the opening balance move it back, keeping the balance', function () {
    $account = accountOpenedLater();
    $pdf = storedPdf($account, 998.43, openingRows());

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertJsonPath('opening_shift', [
            'date' => '2026-12-09',
            'amount' => 2483.74,
            'new_date' => '2026-10-12',
            'new_amount' => 998.43,
            'rows' => 2,
            'matches_statement' => true,
        ]);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id, 'move_opening' => true])
        ->assertSessionHas('success', 'Imported 2 transactions and moved the opening balance back');

    $opening = Transaction::where('account_id', $account->id)->where('type', 'opening')->sole();
    expect(substr((string) $opening->transaction_date, 0, 10))->toBe('2026-10-12')
        ->and($opening->amount)->toEqual(998.43)
        // Unchanged: the rows were already part of the balance it was opened with.
        ->and($account->fresh()->balance)->toEqual(2483.74);

    // Nothing left to move on a second look.
    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertJsonPath('opening_shift', null);
});

test('without moving the opening balance, older rows are added on top of it', function () {
    $account = accountOpenedLater();

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => storedPdf($account, 998.43, openingRows()), 'account_id' => $account->id]);

    expect($account->fresh()->balance)->toEqual(3969.05);
});

test('a moved opening balance can go below zero, or away', function (float $balance, ?float $amount, ?string $direction) {
    $account = accountOpenedLater($balance);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => storedPdf($account, null, openingRows()), 'account_id' => $account->id, 'move_opening' => true]);

    $opening = Transaction::where('account_id', $account->id)->where('type', 'opening')->first();
    expect($opening?->amount)->toEqual($amount)
        ->and($opening?->transfer_direction)->toBe($direction)
        ->and($account->fresh()->balance)->toEqual($balance);
})->with([
    'below zero' => [1000.00, 485.31, 'out'],
    'to nothing' => [1485.31, null, null],
]);

test('the opening balance is not moved when something else predates it', function () {
    $account = accountOpenedLater();
    Transaction::factory()->for($account)->create(['user_id' => $account->user_id, 'type' => 'expense', 'amount' => 10, 'transaction_date' => '2026-11-01']);

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => storedPdf($account, 998.43, openingRows()), 'account_id' => $account->id])
        ->assertJsonPath('opening_shift', null);
});

test('CSV rows from before the opening balance can move it too', function () {
    $account = accountOpenedLater(500);
    $csv = fn () => UploadedFile::fake()->createWithContent('bank.csv', "Date,Description,Amount\n2026-11-02,Coffee,-4.50\n2026-12-10,Lunch,-12.00\n");

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $csv(), 'account_id' => $account->id])
        ->assertJsonPath('opening_shift.new_amount', 504.5)
        ->assertJsonPath('opening_shift.rows', 1)
        ->assertJsonPath('opening_shift.matches_statement', null);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $csv(), 'account_id' => $account->id, 'move_opening' => true]);

    // Only the row after the opening balance changes it.
    expect($account->fresh()->balance)->toEqual(488.00);
});

// ── Ledger rules ────────────────────────────────────────────────────────────

test('the balance computed in SQL agrees with the stored balance for every type', function () {
    $account = statementAccount();
    $make = fn (string $type, float $amount, ?string $direction = null) => Transaction::factory()->for($account)->create([
        'user_id' => $account->user_id, 'type' => $type, 'amount' => $amount, 'transfer_direction' => $direction, 'transaction_date' => '2026-10-01',
    ]);
    $make('opening', 100);
    $make('opening', 30, 'out');
    $make('adjustment', 12.5);
    $make('adjustment', 2.25, 'out');
    $make('income', 40);
    $make('expense', 15);
    $make('transfer', 20, 'in');
    $make('transfer', 5, 'out');

    // 100 - 30 + 12.50 - 2.25 + 40 - 15 + 20 - 5
    expect($account->fresh()->balance)->toEqual(120.25)
        ->and($account->fresh()->balanceBefore('2026-10-02'))->toEqual(120.25)
        ->and($account->moneyInOut('2026-10-01', '2026-10-01 23:59:59'))->toEqual(['in' => 172.5, 'out' => 52.25]);
});

test('the web pages refuse to edit a balance adjustment', function () {
    $account = statementAccount();
    $adjustment = Transaction::factory()->for($account)->create(['user_id' => $account->user_id, 'type' => 'adjustment', 'amount' => 5]);

    $this->actingAs($account->user)->get(route('transactions.edit', $adjustment))->assertForbidden();
    $this->actingAs($account->user)->put(route('transactions.update', $adjustment), [
        'account_id' => $account->id, 'type' => 'income', 'amount' => 5, 'description' => 'x', 'transaction_date' => '2026-10-01',
    ])->assertForbidden();
});

test('rows on the opening balance day are part of it too', function () {
    // Moved once already: the balance at the end of Oct 31 was 504.50.
    $account = accountOpenedLater(504.50);
    Transaction::where('account_id', $account->id)->where('type', 'opening')->update(['transaction_date' => '2026-10-31']);
    $csv = fn () => UploadedFile::fake()->createWithContent('bank.csv', "Date,Description,Amount\n2026-10-20,Rent,-100\n2026-10-31,Snack,-7\n");

    $this->actingAs($account->user)
        ->post(route('import.preview'), ['file' => $csv(), 'account_id' => $account->id])
        ->assertJsonPath('opening_shift.rows', 2)
        ->assertJsonPath('opening_shift.new_amount', 611.5);

    $this->actingAs($account->user)
        ->post(route('import.transactions'), ['file' => $csv(), 'account_id' => $account->id, 'move_opening' => true]);

    expect($account->fresh()->balance)->toEqual(504.50);
});

test('a refund on a PDF statement is booked as a refund under the spending category Claude read', function () {
    $account = statementAccount();
    $shopping = Category::create(['user_id' => null, 'name' => 'Shopping', 'type' => 'expense', 'is_active' => true]);
    mockExtractor([
        ['2026-10-03', 'POS Jumia', '9000.00', '', 'Shopping'],
        ['2026-10-06', 'REVERSAL POS Jumia', '', '9000.00', 'Shopping'],
    ]);
    $pdf = fakePdf();
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])->assertStatus(202);
    $this->actingAs($account->user)->post(route('import.preview'), ['file' => $pdf, 'account_id' => $account->id])
        ->assertOk()
        ->assertJsonPath('rows.1.type', 'refund')
        ->assertJsonPath('rows.1.category', 'Shopping');

    $this->actingAs($account->user)->post(route('import.transactions'), ['file' => $pdf, 'account_id' => $account->id]);

    $refund = Transaction::where('description', 'REVERSAL POS Jumia')->first();
    expect($refund->type)->toBe('refund')
        ->and($refund->category_id)->toBe($shopping->id)
        ->and(Transaction::spendByCategory($account->user_id, '2026-10-01', '2026-10-31'))->toBeEmpty();
});

test('a spending category Claude gives a refund survives the read; on other money in it is dropped', function () {
    $extractor = new PdfStatementExtractor;
    $toRows = (new ReflectionMethod($extractor, 'toRows'))->invoke($extractor, [
        ['date' => '2026-10-06', 'description' => 'Refund Jumia', 'amount' => 90, 'direction' => 'in', 'category' => 'Shopping'],
        ['date' => '2026-10-07', 'description' => 'Salary', 'amount' => 900, 'direction' => 'in', 'category' => 'Shopping'],
    ], ['Shopping'], ['Salary']);

    expect($toRows[1][4])->toBe('Shopping')->and($toRows[2][4])->toBe('');
});
