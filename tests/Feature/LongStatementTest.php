<?php

use Anthropic\Messages\Message;
use App\Jobs\ExtractPdfStatement;
use App\Models\AiUsageRecord;
use App\Models\StatementExtraction;
use App\Models\StatementRead;
use App\Models\User;
use App\Services\AiUsage;
use App\Services\Statements\PdfSplitter;
use App\Services\Statements\PdfStatementExtractor;
use App\Services\Statements\Qpdf;
use App\Services\Statements\UnreadableStatement;
use Dompdf\Dompdf;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Smalot\PdfParser\Parser;

/*
 * Haiku charges five times as much for a whole request once its prompt is
 * over 100,000 tokens. Long statements are read in parts to stay under it,
 * and the meter knows the higher price for when one can't be.
 */

const HAIKU = 'claude-haiku-5-5';
const SONNET = 'claude-sonnet-5-5';

beforeEach(fn () => config([
    'services.anthropic.statement_model' => HAIKU,
    'services.anthropic.statement_fallback_model' => SONNET,
]));

/** A splitter whose "PDFs" are page ranges like "1-40", with qpdf faked. */
function fakeSplitter(int $pages, ?string $qpdf = '/usr/bin/qpdf'): PdfSplitter
{
    $splitter = Mockery::mock(PdfSplitter::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $splitter->shouldReceive('qpdf')->andReturn($qpdf);
    $splitter->shouldReceive('pageCount')->andReturn($pages);
    $splitter->shouldReceive('pages')->andReturnUsing(fn ($file, $from, $to) => "{$from}-{$to}");

    return $splitter;
}

/** Counts a page range's tokens from a price per page. */
function tokensPerPage(callable $tokens): Closure
{
    return function (string $range) use ($tokens) {
        [$from, $to] = explode('-', $range);

        return array_sum(array_map($tokens, range((int) $from, (int) $to)));
    };
}

/** A statement answer as the API gives it. */
function statementMessage(array $transactions, ?float $opening = null, ?float $closing = null, ?string $currency = null, string $model = HAIKU, int $input = 60_000, int $output = 20_000, string $stop = 'end_turn'): Message
{
    return Message::fromArray([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => $model,
        'stop_reason' => $stop, 'stop_sequence' => null,
        'content' => [['type' => 'text', 'citations' => null, 'text' => json_encode([
            'transactions' => array_map(fn ($t) => ['date' => $t[0], 'description' => $t[1], 'amount' => abs($t[2]), 'direction' => $t[2] < 0 ? 'out' : 'in'], $transactions),
            'opening_balance' => $opening, 'closing_balance' => $closing, 'currency' => $currency,
        ])]],
        'usage' => ['input_tokens' => $input, 'output_tokens' => $output],
    ]);
}

/** @param  list<string>  $parts  what the splitter cuts the statement into for Haiku */
function longStatementExtractor(array $parts): MockInterface
{
    $splitter = Mockery::mock(PdfSplitter::class);
    $splitter->shouldReceive('split')->andReturnUsing(fn ($model, $pdf) => $model === HAIKU ? $parts : [$pdf]);

    return Mockery::mock(PdfStatementExtractor::class, [$splitter])->makePartial()->shouldAllowMockingProtectedMethods();
}

function promptOf(array $params): string
{
    return $params['messages'][0]['content'][1]['text'];
}

function documentOf(array $params): string
{
    return base64_decode($params['messages'][0]['content'][0]['source']['data']);
}

// ── Price ───────────────────────────────────────────────────────────────────

test('a request over the long-prompt size costs the higher price for all of it', function () {
    $usage = app(AiUsage::class);

    expect($usage->costMicros(HAIKU, 100_000, 10_000))->toBe(15_000)           // $0.10 / $0.50
        ->and($usage->costMicros(HAIKU, 100_001, 10_000))->toBe(75_001)        // $0.50 / $2.50
        ->and($usage->costMicros('anthropic.'.HAIKU, 200_000, 0))->toBe(100_000)
        // Cached tokens count toward the size, and keep their discount on the higher price.
        ->and($usage->costMicros(HAIKU, 120_000, 0, 100_000))->toBe(15_000)
        // Models without a long-prompt price cost the same at any size.
        ->and($usage->costMicros(SONNET, 200_000, 10_000))->toBe(500_000);
});

test('a long statement is reserved at the price of its parts', function (int $parts, int $cost) {
    $read = app(AiUsage::class)->reserve(User::factory()->create(), 10, 150_000, $parts);

    // 150,000 in and an estimated 52,500 out.
    expect($read->cost_micros)->toBe($cost)
        ->and($read->input_tokens)->toBe(150_000);
})->with([
    'in two parts' => [2, 41_250],
    'whole' => [1, 206_250],
]);

// ── Cutting ─────────────────────────────────────────────────────────────────

test('a long statement is cut into whole pages that each stay under the limit', function () {
    $parts = fakeSplitter(40)->split(HAIKU, '1-40', tokensPerPage(fn () => 4500));

    expect($parts)->toBe(['1-20', '21-40']);
});

test('a part that is still too long because its pages are denser is cut again', function () {
    // 118,000 tokens, but 90,000 of them on the last 12 pages.
    $tokens = tokensPerPage(fn ($page) => $page <= 28 ? 1000 : 7500);
    $parts = fakeSplitter(40)->split(HAIKU, '1-40', $tokens);

    expect(implode(',', $parts))->toStartWith('1-')->toEndWith('-40')
        ->and(max(array_map($tokens, $parts)))->toBeLessThanOrEqual(95_000)
        ->and(array_sum(array_map(tokensPerPage(fn () => 1), $parts)))->toBe(40);
});

test('pages are assumed full when their tokens cannot be counted', function (int $pages, array $parts) {
    expect(fakeSplitter($pages)->split(HAIKU, "1-{$pages}", fn () => null))->toBe($parts);
})->with([
    'too long' => [40, ['1-20', '21-40']],
    'short enough even if every page is full' => [20, ['1-20']],
]);

test('a short statement of very dense pages is still counted, and cut', function () {
    expect(fakeSplitter(20)->split(HAIKU, '1-20', tokensPerPage(fn () => 6000)))->toBe(['1-10', '11-20']);
});

test('a statement is read whole when cutting it would not help or cannot be done', function (PdfSplitter $splitter, string $model, int $perPage) {
    expect($splitter->split($model, '1-40', tokensPerPage(fn () => $perPage)))->toBe(['1-40']);
})->with([
    'short enough' => [fn () => fakeSplitter(40), HAIKU, 1500],
    'just under the long-prompt price' => [fn () => fakeSplitter(40), HAIKU, 2250],
    'no long-prompt price' => [fn () => fakeSplitter(40), SONNET, 4500],
    'qpdf is not installed' => [fn () => fakeSplitter(40, qpdf: null), HAIKU, 4500],
]);

test('a PDF qpdf cannot cut is read whole, and reported', function () {
    Exceptions::fake();
    $splitter = Mockery::mock(PdfSplitter::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $splitter->shouldReceive('qpdf')->andReturn('/usr/bin/false');

    expect($splitter->split(HAIKU, '%PDF', fn () => 150_000))->toBe(['%PDF']);
    Exceptions::assertReported(fn (RuntimeException $e) => str_contains($e->getMessage(), 'qpdf could not split'));
});

test('the number of parts is known before the read, to price it', function () {
    expect(fakeSplitter(40)->parts(HAIKU, 40, 150_000))->toBe(2)
        ->and(fakeSplitter(40)->parts(HAIKU, 40, 90_000))->toBe(1)
        ->and(fakeSplitter(40)->parts(HAIKU, 40, null))->toBe(2)
        ->and(fakeSplitter(20)->parts(HAIKU, 20, null))->toBe(1)
        ->and(fakeSplitter(40)->parts(HAIKU, 1, 150_000))->toBe(1)
        ->and(fakeSplitter(40)->parts(SONNET, 40, 150_000))->toBe(1)
        ->and(fakeSplitter(40, qpdf: null)->parts(HAIKU, 40, 150_000))->toBe(1);
});

test('qpdf cuts a real PDF into its pages, in order', function () {
    Exceptions::fake();
    $dompdf = new Dompdf;
    $dompdf->loadHtml(implode('<div style="page-break-after: always"></div>', array_map(fn ($n) => "<p>Page number {$n}</p>", range(1, 24))));
    $dompdf->render();

    $parts = (new PdfSplitter)->split(HAIKU, $dompdf->output(), fn () => null);
    // Not cutting isn't an error to the user, so say here what went wrong.
    expect(array_map(fn ($e) => $e->getMessage(), Exceptions::reported()))->toBe([]);

    $text = array_map(fn ($part) => array_map(fn ($page) => trim($page->getText()), (new Parser)->parseContent($part)->getPages()), $parts);
    expect($text)->toBe([
        array_map(fn ($n) => "Page number {$n}", range(1, 12)),
        array_map(fn ($n) => "Page number {$n}", range(13, 24)),
    ]);
})->skip(fn () => Qpdf::find() === null, 'qpdf is not installed');

// ── Reading ─────────────────────────────────────────────────────────────────

test('the parts are read in order and put back together as one statement', function () {
    $sent = [];
    $answers = [
        statementMessage([['2026-10-01', 'Salary', 5000], ['2026-10-12', 'POS Shoprite', -1500.5]], opening: 100, currency: 'ngn'),
        statementMessage([]), // a page of terms, say
        statementMessage([['2026-10-30', 'Airtime', -99.5]], closing: 3500),
    ];
    $extractor = longStatementExtractor(['pages 1-14', 'pages 15-28', 'pages 29-40']);
    $extractor->shouldReceive('request')->times(3)->andReturnUsing(function (array $params) use (&$sent, &$answers) {
        $sent[] = $params;

        return array_shift($answers);
    });

    $result = $extractor->extract('%PDF', ['expense' => ['Groceries'], 'income' => ['Salary']]);

    expect(array_column($result['rows'], 1))->toBe(['Description', 'Salary', 'POS Shoprite', 'Airtime'])
        ->and($result['reconciles'])->toBeTrue()
        ->and($result['opening_balance'])->toBe(100.0)
        ->and($result['currency'])->toBe('NGN')
        ->and($result['reads'])->toHaveCount(3)
        ->and($result['input_tokens'])->toBe(180_000)
        ->and(array_map(documentOf(...), $sent))->toBe(['pages 1-14', 'pages 15-28', 'pages 29-40'])
        // Later parts are told what came before: the year is often only on page 1.
        ->and(promptOf($sent[0]))->toContain('part 1', 'Groceries')->not->toContain('before this one')
        ->and(promptOf($sent[2]))->toContain('part 3', 'from 2026-10-01 to 2026-10-12 in ngn', '- 2026-10-12 | POS Shoprite | out | 1500.5', 'Groceries');
});

test('a statement read in one go is asked for as before', function () {
    $extractor = longStatementExtractor(['%PDF']);
    $extractor->shouldReceive('request')->once()
        ->withArgs(fn (array $params) => promptOf($params) === 'List the transactions in this statement.')
        ->andReturn(statementMessage([['2026-10-01', 'Salary', 5000]]));

    expect($extractor->extract('%PDF')['reads'])->toHaveCount(1);
});

test('parts that do not add up together are read again whole by the fallback model', function () {
    $extractor = longStatementExtractor(['a', 'b']);
    $extractor->shouldReceive('request')->times(3)->andReturn(
        statementMessage([['2026-10-01', 'Salary', 5000]], opening: 0),
        statementMessage([['2026-10-30', 'Airtime', -100]], closing: 4000),
        statementMessage([['2026-10-01', 'Salary', 5000], ['2026-10-15', 'Rent', -900], ['2026-10-30', 'Airtime', -100]], 0, 4000, model: SONNET, input: 120_000),
    );

    $result = $extractor->extract('%PDF');

    expect($result['model'])->toBe(SONNET)
        ->and($result['reconciles'])->toBeTrue()
        ->and($result['rows'])->toHaveCount(4)
        ->and(array_column($result['reads'], 'model'))->toBe([HAIKU, HAIKU, SONNET]);
});

test('a fallback read that fails leaves the first one standing, and is still costed', function () {
    $extractor = longStatementExtractor(['a']);
    $extractor->shouldReceive('request')->twice()->andReturn(
        statementMessage([['2026-10-01', 'Salary', 5000]], 0, 4000),
        statementMessage([], model: SONNET, stop: 'max_tokens'),
    );

    $result = $extractor->extract('%PDF');

    expect($result['model'])->toBe(HAIKU)
        ->and($result['reconciles'])->toBeFalse()
        ->and(array_column($result['reads'], 'model'))->toBe([HAIKU, SONNET]);
});

test('when the API fails on the fallback read, the first one stands and is charged', function () {
    Exceptions::fake();
    $extractor = longStatementExtractor(['a', 'b']);
    $extractor->shouldReceive('request')->times(3)->andReturnUsing(function (array $params) {
        static $calls = 0;

        return match (++$calls) {
            1 => statementMessage([['2026-10-01', 'Salary', 5000]], opening: 0),
            2 => statementMessage([['2026-10-30', 'Airtime', -100]], closing: 4000),
            default => throw new RuntimeException('overloaded'),
        };
    });

    $read = runRead($extractor)->fresh();
    $stored = StatementExtraction::sole();

    expect($read->status)->toBe(StatementRead::DONE)
        ->and(AiUsageRecord::pluck('cost_micros')->all())->toBe([16_000, 16_000])
        ->and($stored->rows)->toHaveCount(3)
        ->and($stored->reconciles)->toBeFalse();
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'overloaded');
});

test('a statement with no transactions in any part says so', function () {
    $extractor = longStatementExtractor(['a', 'b']);
    $extractor->shouldReceive('request')->twice()->andReturn(statementMessage([]));

    expect(fn () => $extractor->extract('%PDF'))->toThrow(UnreadableStatement::class, 'No transactions were found');
});

// ── Paying for a read that stops part way ───────────────────────────────────

function runRead(PdfStatementExtractor $extractor): StatementRead
{
    Storage::fake('local');
    Storage::disk('local')->put('s.pdf', '%PDF');
    $user = User::factory()->create();
    $read = app(AiUsage::class)->reserve($user, 10, 120_000, 2);
    $job = new ExtractPdfStatement($user->id, 'file', 'content', 's.pdf', $read->id);

    $run = new Fiber(fn () => $job->handle($extractor, app(AiUsage::class)));

    try {
        $run->start();
    } catch (Throwable $e) {
        $job->failed($e);
    }
    if (! $run->isTerminated()) {
        // Stopped mid-call (see timeRunsOut): the worker fails a fresh copy of the job.
        unserialize(serialize($job))->failed(new TimeoutExceededException);
    }

    return $read;
}

test('each part is charged at its own price', function () {
    $extractor = longStatementExtractor(['a', 'b']);
    $extractor->shouldReceive('request')->twice()->andReturn(statementMessage([['2026-10-01', 'Salary', 5000]]));

    $read = runRead($extractor)->fresh();

    // 60,000 in and 20,000 out each. Together they'd be over the long-prompt size.
    expect($read->status)->toBe(StatementRead::DONE)
        ->and($read->cost_micros)->toBe(32_000)
        ->and(AiUsageRecord::pluck('cost_micros')->all())->toBe([16_000, 16_000]);
});

test('when the API fails part way, the parts already read are charged but the read is given back', function () {
    Exceptions::fake();
    $extractor = longStatementExtractor(['a', 'b']);
    $extractor->shouldReceive('request')->twice()->andReturnUsing(function () {
        static $calls = 0;

        return ++$calls === 1 ? statementMessage([['2026-10-01', 'Salary', 5000]]) : throw new RuntimeException('overloaded');
    });

    $read = runRead($extractor)->fresh();

    expect($read->status)->toBe(StatementRead::FAILED)
        ->and(AiUsageRecord::sole()->cost_micros)->toBe(16_000)
        ->and(app(AiUsage::class)->readsThisMonth($read->user))->toBe(0);
    Exceptions::assertReported(RuntimeException::class);
});

test('when the API fails on the first part, nothing is charged', function () {
    $extractor = longStatementExtractor(['a', 'b']);
    $extractor->shouldReceive('request')->once()->andThrow(new RuntimeException('overloaded'));

    expect(runRead($extractor)->fresh())->toBeNull()
        ->and(AiUsageRecord::count())->toBe(0);
});

/** A model call during which the worker stops the job: it's never answered, and nothing after it runs. */
function timeRunsOut(): mixed
{
    return Fiber::suspend();
}

test('when the job is stopped part way, the calls it had finished are charged', function () {
    $extractor = longStatementExtractor(['a', 'b']);
    // Both parts are read, then time runs out during the fallback model's read.
    $extractor->shouldReceive('request')->times(3)->andReturnUsing(function () {
        static $calls = 0;

        return match (++$calls) {
            1 => statementMessage([['2026-10-01', 'Salary', 5000]], opening: 0),
            2 => statementMessage([['2026-10-30', 'Airtime', -100]], closing: 4000),
            default => timeRunsOut(),
        };
    });

    $read = runRead($extractor)->fresh();

    expect($read->status)->toBe(StatementRead::FAILED)
        ->and($read->cost_micros)->toBe(32_000)
        ->and($read->input_tokens)->toBe(120_000)
        ->and(AiUsageRecord::pluck('cost_micros')->all())->toBe([16_000, 16_000])
        ->and(app(AiUsage::class)->spentThisMonth($read->user))->toBe(32_000)
        ->and(app(AiUsage::class)->readsThisMonth($read->user))->toBe(0);
});

test('when the job is stopped before any call finished, nothing is charged', function () {
    $extractor = longStatementExtractor(['a']);
    $extractor->shouldReceive('request')->once()->andReturnUsing(timeRunsOut(...));

    expect(runRead($extractor)->fresh())->toBeNull()
        ->and(AiUsageRecord::count())->toBe(0);
});

test('a read that was settled is not charged again if the job fails after it', function () {
    $extractor = longStatementExtractor(['a']);
    $extractor->shouldReceive('request')->once()->andReturn(statementMessage([['2026-10-01', 'Salary', 5000]]));
    $read = runRead($extractor);

    (new ExtractPdfStatement($read->user_id, 'file', 'content', 's.pdf', $read->id))->failed(new TimeoutExceededException);

    expect(AiUsageRecord::sole()->cost_micros)->toBe(16_000);
});
