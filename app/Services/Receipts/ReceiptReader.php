<?php

namespace App\Services\Receipts;

use Anthropic\Bedrock\MantleClient;
use Anthropic\Client;
use Illuminate\Http\UploadedFile;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;
use Throwable;

/**
 * Reads a receipt (a photo or a PDF) with Claude: the shop, date, items,
 * totals, how it was paid and the user's category that best fits.
 *
 * Photos are turned upright and shrunk to at most 1568px on the long side
 * before they're sent: bigger costs more tokens and reads no better.
 *
 * A cheap, fast model reads the receipt first. When it couldn't read the
 * total, or the items, tax and total it read don't add up, a stronger model
 * reads it again; both reads are listed in 'reads' so each is costed, the
 * re-read too when it fails and the first read is kept.
 */
class ReceiptReader
{
    /** Claude's vision sees no more than this on an image's long side. */
    private const MAX_EDGE = 1568;

    /** Items, tax and total may disagree by rounding: this share of the total, or 0.05. */
    private const ADD_UP_TOLERANCE = 0.01;

    private const SYSTEM = <<<'PROMPT'
        You read receipts, invoices and bills from a photo or a PDF, so the purchase can be recorded in a personal budgeting app. Accuracy matters more than anything else: the user's records are built from your output, and they will only glance at it before saving.

        - is_receipt: false when the image isn't a receipt, invoice or bill (a selfie, a chat screenshot, a bank statement listing many transactions). Then leave the other fields null or empty.
        - merchant: the shop, restaurant or company paid, as the short name a person would write in their budget ("Shoprite Lekki", "Chicken Republic", "Uber"), not the legal entity ("Shoprite Checkers Nigeria Ltd"), an address or a line item. Null if it isn't printed.
        - date: the date of the purchase as YYYY-MM-DD. Receipts write dates in different orders; use the country, currency and today's date (given below) to tell whether the day or the month comes first. A receipt is never dated after today. Null if no date is printed.
        - items: each line bought, in order: its name as a person would say it ("Rice 5kg", not "RCE5KG GOLDEN PNY"), and its line amount (quantity times price) as printed. Leave out subtotals, tax, discounts, tips, payment lines and change. At most 40 lines; empty when none are itemised.
        - subtotal, tax, discount, tip: as printed, positive numbers, or null when the receipt doesn't show them. tax_included is true when the item prices already include the tax ("VAT incl.").
        - total: the amount actually paid: the grand total after tax, discounts, service charge and tip; not the subtotal, the amount tendered or the change. A positive number without currency symbols or thousands separators. Null if you can't read it with confidence: a missing total is better than a wrong one.
        - currency: the ISO 4217 code of the total, from its symbol, the country or the language; null if you can't tell.
        - payment_method: "cash", "card", "transfer", "mobile_money" or null when the receipt doesn't say. card_last4: the card's last four digits when printed, else null.
        - is_refund: true when this is a refund, return or credit note (money back to the customer), not a purchase.
        - category: when the user's spending categories are listed, the one that best fits what was mostly bought (a supermarket receipt of food is groceries, a restaurant bill is eating out, a ride is transport); null when none clearly fits.
        - legible: false when the photo is too blurred, dark, cut off or faded to read the total with confidence.
        PROMPT;

    /**
     * @param  list<string>  $categories  the user's spending category names, to suggest one
     * @param  string|null  $today  the user's date today, YYYY-MM-DD, to tell day from month and reject future dates
     * @param  string|null  $currency  the user's main currency, a hint for receipts that don't print one
     * @return array{is_receipt: bool, legible: bool, merchant: ?string, date: ?string, items: list<array{name: string, amount: float}>, subtotal: ?float, tax: ?float, tax_included: bool, discount: ?float, tip: ?float, total: ?float, currency: ?string, payment_method: ?string, card_last4: ?string, is_refund: bool, category: ?string, adds_up: ?bool, model: string, input_tokens: int, output_tokens: int, reads: list<array{model: string, input_tokens: int, output_tokens: int}>}
     *
     * @throws UnreadableReceipt
     */
    public function read(UploadedFile $file, array $categories = [], ?string $today = null, ?string $currency = null): array
    {
        $categories = array_values(array_unique($categories));
        $attachment = $this->attachment($file);

        $first = $this->readWith((string) config('services.anthropic.receipt_model'), $attachment, $categories, $today, $currency);
        $fallback = (string) config('services.anthropic.receipt_fallback_model');

        $unsure = $first['is_receipt'] && ($first['total'] === null || ! $first['legible'] || $first['adds_up'] === false);
        if (! $unsure || $fallback === '' || $fallback === $first['model']) {
            return $first;
        }

        try {
            $second = $this->readWith($fallback, $attachment, $categories, $today, $currency);
        } catch (UnreadableReceipt $e) {
            // Keep the first read, but the failed re-read was paid for too.
            if ($e->usage === null) {
                return $first;
            }
            $first['reads'][] = $e->usage;
            $first['input_tokens'] += $e->usage['input_tokens'];
            $first['output_tokens'] += $e->usage['output_tokens'];

            return $first;
        }

        // The second read wins unless it's worse: no total where the first had one.
        $best = $second['total'] === null && $first['total'] !== null ? $first : $second;
        $best['reads'] = [...$first['reads'], ...$second['reads']];
        $best['input_tokens'] = $first['input_tokens'] + $second['input_tokens'];
        $best['output_tokens'] = $first['output_tokens'] + $second['output_tokens'];

        return $best;
    }

    /**
     * @param  array<string, mixed>  $attachment
     * @param  list<string>  $categories
     */
    protected function readWith(string $model, array $attachment, array $categories, ?string $today, ?string $currency): array
    {
        $instruction = 'Read this receipt.';
        if ($today !== null) {
            $instruction .= "\nToday is {$today}.";
        }
        if ($currency !== null) {
            $instruction .= "\nThe user mostly spends in {$currency}.";
        }
        if ($categories !== []) {
            $instruction .= "\n\nThe user's spending categories: ".implode('; ', $categories);
        }

        $response = $this->call([
            'model' => $model,
            'maxTokens' => 8000,
            'system' => self::SYSTEM,
            'messages' => [[
                'role' => 'user',
                'content' => [$attachment, ['type' => 'text', 'text' => $instruction]],
            ]],
            'outputConfig' => [
                'effort' => 'low',
                'format' => ['type' => 'json_schema', 'schema' => self::schema($categories)],
            ],
        ]);

        $usage = ['model' => $response['model'], 'input_tokens' => $response['input_tokens'], 'output_tokens' => $response['output_tokens']];

        if ($response['stop_reason'] === 'refusal') {
            throw new UnreadableReceipt('This file could not be read. Try another photo, or add the transaction by hand.', $usage);
        }

        $data = json_decode($response['text'], true);
        if (! is_array($data)) {
            throw new UnreadableReceipt('This receipt could not be read. Try again, or add the transaction by hand.', $usage);
        }

        $read = [
            'is_receipt' => (bool) ($data['is_receipt'] ?? false),
            'legible' => (bool) ($data['legible'] ?? false),
            'merchant' => self::text($data['merchant'] ?? null, 255),
            'date' => self::date($data['date'] ?? null, $today),
            'items' => self::items($data['items'] ?? []),
            'subtotal' => self::money($data['subtotal'] ?? null),
            'tax' => self::money($data['tax'] ?? null),
            'tax_included' => (bool) ($data['tax_included'] ?? false),
            'discount' => self::money($data['discount'] ?? null),
            'tip' => self::money($data['tip'] ?? null),
            'total' => self::money($data['total'] ?? null),
            'currency' => is_string($data['currency'] ?? null) && preg_match('/^[A-Za-z]{3}$/', $data['currency']) ? strtoupper($data['currency']) : null,
            'payment_method' => in_array($data['payment_method'] ?? null, ['cash', 'card', 'transfer', 'mobile_money'], true) ? $data['payment_method'] : null,
            'card_last4' => is_string($data['card_last4'] ?? null) && preg_match('/^\d{4}$/', $data['card_last4']) ? $data['card_last4'] : null,
            'is_refund' => (bool) ($data['is_refund'] ?? false),
            'category' => is_string($data['category'] ?? null) && in_array($data['category'], $categories, true) ? $data['category'] : null,
        ];

        return [...$read, 'adds_up' => self::addsUp($read), ...$usage, 'reads' => [$usage]];
    }

    /**
     * Whether the items, tax, discount and tip account for the total; null
     * when there's too little to check. Tax printed as "included" is
     * already in the item prices.
     *
     * @param  array{items: list<array{name: string, amount: float}>, subtotal: ?float, tax: ?float, tax_included: bool, discount: ?float, tip: ?float, total: ?float}  $read
     */
    public static function addsUp(array $read): ?bool
    {
        $total = $read['total'];
        if ($total === null) {
            return null;
        }

        $base = $read['items'] !== [] ? array_sum(array_column($read['items'], 'amount')) : $read['subtotal'];
        if ($base === null) {
            return null;
        }

        $extras = ($read['tip'] ?? 0) - ($read['discount'] ?? 0);
        $tax = $read['tax'] ?? 0;
        $tolerance = max(0.05, $total * self::ADD_UP_TOLERANCE);

        // Tax on top or included; receipts don't always say which, so either fits.
        foreach ([$base + $tax + $extras, $base + $extras] as $candidate) {
            if (abs($candidate - $total) <= $tolerance) {
                return true;
            }
        }

        return false;
    }

    /**
     * One request to Claude, on the Claude API or Amazon Bedrock.
     *
     * @param  array<string, mixed>  $params
     * @return array{text: string, stop_reason: ?string, model: string, input_tokens: int, output_tokens: int}
     */
    protected function call(array $params): array
    {
        if (config('services.anthropic.driver') === 'bedrock') {
            $params['model'] = str_starts_with($params['model'], 'anthropic.') ? $params['model'] : 'anthropic.'.$params['model'];
            $message = (new MantleClient(awsRegion: config('services.anthropic.aws_region')))->messages->create(...$params);
        } else {
            $message = (new Client(apiKey: config('services.anthropic.key') ?: null))->messages->create(...$params);
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return [
            'text' => $text,
            'stop_reason' => $message->stopReason,
            'model' => (string) $message->model,
            'input_tokens' => $message->usage->inputTokens,
            'output_tokens' => $message->usage->outputTokens,
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws UnreadableReceipt when the image can't be opened (nothing was sent, so nothing is charged)
     */
    private function attachment(UploadedFile $file): array
    {
        if (strtolower($file->getClientOriginalExtension()) === 'pdf' || $file->getMimeType() === 'application/pdf') {
            return ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode((string) file_get_contents($file->getRealPath()))]];
        }

        $resized = tempnam(sys_get_temp_dir(), 'receipt').'.jpg';
        try {
            Image::load($file->getRealPath())
                ->orientation()
                ->fit(Fit::Max, self::MAX_EDGE, self::MAX_EDGE)
                ->format('jpg')
                ->quality(85)
                ->save($resized);

            return ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode((string) file_get_contents($resized))]];
        } catch (Throwable $e) {
            report($e);

            throw new UnreadableReceipt('This image could not be opened. Try a JPG or PNG photo.');
        } finally {
            @unlink($resized);
        }
    }

    private static function money(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }
        $amount = round(abs((float) $value), 2);

        return $amount > 0 ? $amount : null;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $text = trim(preg_replace('/\s+/u', ' ', mb_substr($value, 0, $max)));

        return $text !== '' ? $text : null;
    }

    /** A real YYYY-MM-DD date, not after today (a misread year, usually). */
    private static function date(mixed $value, ?string $today): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $today !== null && $value > $today ? null : $value;
    }

    /**
     * @return list<array{name: string, amount: float}>
     */
    private static function items(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $clean = [];
        foreach (array_slice($items, 0, 40) as $item) {
            $name = self::text($item['name'] ?? null, 80);
            $amount = is_numeric($item['amount'] ?? null) ? round((float) $item['amount'], 2) : null;
            if ($name !== null && $amount !== null) {
                $clean[] = ['name' => $name, 'amount' => $amount];
            }
        }

        return $clean;
    }

    /**
     * @param  list<string>  $categories  allowed category names; none means no category field
     */
    private static function schema(array $categories): array
    {
        $nullable = fn (string $type) => ['anyOf' => [['type' => $type], ['type' => 'null']]];
        $properties = [
            'is_receipt' => ['type' => 'boolean'],
            'legible' => ['type' => 'boolean'],
            'merchant' => $nullable('string'),
            'date' => ['anyOf' => [['type' => 'string', 'description' => 'YYYY-MM-DD'], ['type' => 'null']]],
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => ['name' => ['type' => 'string'], 'amount' => ['type' => 'number']],
                    'required' => ['name', 'amount'],
                    'additionalProperties' => false,
                ],
            ],
            'subtotal' => $nullable('number'),
            'tax' => $nullable('number'),
            'tax_included' => ['type' => 'boolean'],
            'discount' => $nullable('number'),
            'tip' => $nullable('number'),
            'total' => $nullable('number'),
            'currency' => $nullable('string'),
            'payment_method' => ['anyOf' => [['type' => 'string', 'enum' => ['cash', 'card', 'transfer', 'mobile_money']], ['type' => 'null']]],
            'card_last4' => $nullable('string'),
            'is_refund' => ['type' => 'boolean'],
        ];
        if ($categories !== []) {
            $properties['category'] = ['anyOf' => [['type' => 'string', 'enum' => $categories], ['type' => 'null']]];
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
