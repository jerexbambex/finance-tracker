<?php

use App\Services\Receipts\ReceiptReader;
use App\Services\Receipts\UnreadableReceipt;
use Illuminate\Http\UploadedFile;

/**
 * A reader whose calls to Claude answer each of $answers in turn (JSON-encoded
 * when an array), and remember what was sent.
 */
function fakeReader(array|string ...$answers): ReceiptReader
{
    return new class($answers) extends ReceiptReader
    {
        public array $sent = [];

        public function __construct(private array $answers) {}

        protected function call(array $params): array
        {
            $this->sent[] = $params;
            $answer = array_shift($this->answers);

            return [
                'text' => is_array($answer) ? json_encode($answer) : (string) $answer,
                'stop_reason' => $answer === '' ? 'refusal' : 'end_turn',
                'model' => $params['model'],
                'input_tokens' => 1600,
                'output_tokens' => 120,
            ];
        }
    };
}

function receiptAnswer(array $overrides = []): array
{
    return [
        'is_receipt' => true, 'legible' => true, 'merchant' => 'Chicken Republic', 'date' => '2026-12-11',
        'items' => [['name' => 'Refuel meal', 'amount' => 3500], ['name' => 'Chapman', 'amount' => 1700]],
        'subtotal' => 5200, 'tax' => null, 'tax_included' => false, 'discount' => null, 'tip' => null,
        'total' => 5200, 'currency' => 'NGN', 'payment_method' => 'card', 'card_last4' => '4421', 'is_refund' => false,
        'category' => 'Eating out',
        ...$overrides,
    ];
}

beforeEach(function () {
    config(['services.anthropic.receipt_model' => 'claude-haiku-5-5', 'services.anthropic.receipt_fallback_model' => 'claude-sonnet-5-5']);
});

test('a photo is shrunk and sent as a JPEG, with today and the user\'s currency, and the answer is cleaned up', function () {
    $reader = fakeReader(receiptAnswer([
        'merchant' => '  Chicken   Republic ', 'total' => -5200.004, 'currency' => 'ngn', 'category' => 'Not one of theirs', 'card_last4' => '44',
    ]));

    $read = $reader->read(UploadedFile::fake()->image('big.png', 4000, 3000), ['Eating out', 'Groceries'], '2026-12-14', 'NGN');

    expect($read)->toMatchArray([
        'merchant' => 'Chicken Republic',
        'total' => 5200.0,
        'currency' => 'NGN',
        'date' => '2026-12-11',
        'category' => null,
        'card_last4' => null,
        'adds_up' => true,
        'model' => 'claude-haiku-5-5',
    ]);
    expect($read['items'])->toBe([['name' => 'Refuel meal', 'amount' => 3500.0], ['name' => 'Chapman', 'amount' => 1700.0]]);

    $sent = $reader->sent[0];
    $image = $sent['messages'][0]['content'][0];
    expect($image['type'])->toBe('image')
        ->and($image['source']['mediaType'])->toBe('image/jpeg')
        ->and($sent['messages'][0]['content'][1]['text'])->toContain('Today is 2026-12-14')->toContain('mostly spends in NGN');
    [$width, $height] = getimagesizefromstring(base64_decode($image['source']['data']));
    expect(max($width, $height))->toBeLessThanOrEqual(1568);
    expect($sent['outputConfig']['format']['schema']['properties']['category']['anyOf'][0]['enum'])->toBe(['Eating out', 'Groceries']);
    // Read once: it added up.
    expect($reader->sent)->toHaveCount(1);
});

test('a date after today is a misread, and is dropped', function () {
    $read = fakeReader(receiptAnswer(['date' => '2027-12-11']))->read(UploadedFile::fake()->image('r.jpg'), [], '2026-12-14');

    expect($read['date'])->toBeNull();
});

test('a total that doesn\'t add up is read again by the stronger model, and both reads are listed', function () {
    $reader = fakeReader(receiptAnswer(['total' => 9200]), receiptAnswer(['total' => 5200]));

    $read = $reader->read(UploadedFile::fake()->image('r.jpg'));

    expect($reader->sent[1]['model'])->toBe('claude-sonnet-5-5')
        ->and($read['total'])->toBe(5200.0)
        ->and($read['adds_up'])->toBeTrue()
        ->and(array_column($read['reads'], 'model'))->toBe(['claude-haiku-5-5', 'claude-sonnet-5-5'])
        ->and($read['input_tokens'])->toBe(3200);
});

test('the first read is kept when the re-read finds no total', function () {
    $reader = fakeReader(receiptAnswer(['legible' => false]), receiptAnswer(['total' => null]));

    $read = $reader->read(UploadedFile::fake()->image('r.jpg'));

    expect($read['total'])->toBe(5200.0)
        ->and($read['reads'])->toHaveCount(2);
});

test('a re-read that fails keeps the first read, and is still listed so it is charged', function () {
    $reader = fakeReader(receiptAnswer(['total' => null]), '');

    $read = $reader->read(UploadedFile::fake()->image('r.jpg'));

    expect($read['merchant'])->toBe('Chicken Republic')
        ->and(array_column($read['reads'], 'model'))->toBe(['claude-haiku-5-5', 'claude-sonnet-5-5'])
        ->and($read['input_tokens'])->toBe(3200);
});

test('no re-read when there is no fallback model', function () {
    config(['services.anthropic.receipt_fallback_model' => '']);
    $reader = fakeReader(receiptAnswer(['total' => null]));

    $reader->read(UploadedFile::fake()->image('r.jpg'));

    expect($reader->sent)->toHaveCount(1);
});

test('items, tax, discount and tip are checked against the total', function (array $read, ?bool $expected) {
    $base = ['items' => [], 'subtotal' => null, 'tax' => null, 'tax_included' => false, 'discount' => null, 'tip' => null, 'total' => 100.0];

    expect(ReceiptReader::addsUp([...$base, ...$read]))->toBe($expected);
})->with([
    'tax on top' => [['subtotal' => 93.02, 'tax' => 6.98], true],
    'tax included' => [['items' => [['name' => 'a', 'amount' => 60.0], ['name' => 'b', 'amount' => 40.0]], 'tax' => 6.98, 'tax_included' => true], true],
    'discount and tip' => [['subtotal' => 95.0, 'discount' => 5.0, 'tip' => 10.0], true],
    'misread total' => [['subtotal' => 80.0], false],
    'nothing to check' => [[], null],
]);

test('a PDF receipt is sent as a document', function () {
    $reader = fakeReader(receiptAnswer(['date' => 'Dec 11', 'items' => [], 'subtotal' => null]));

    $read = $reader->read(UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%%EOF"));

    expect($reader->sent[0]['messages'][0]['content'][0]['type'])->toBe('document')
        ->and($read['date'])->toBeNull();
});

test('a refusal is unreadable, with its usage so it is still charged', function () {
    $reader = fakeReader('');

    expect(fn () => $reader->read(UploadedFile::fake()->image('r.jpg')))
        ->toThrow(fn (UnreadableReceipt $e) => expect($e->usage['input_tokens'])->toBe(1600));
});
