<?php

namespace App\Services\Statements;

use Anthropic\Bedrock\MantleClient;
use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Anthropic\Messages\Message;
use App\Models\Transaction;
use Throwable;

/**
 * Reads the transactions out of a PDF bank statement with Claude.
 *
 * PDF statements have no columns to map: every bank lays them out
 * differently, and some are scans. Claude reads the document and returns
 * structured rows, which are then written as a plain table with fixed headers
 * (Date, Description, Money out, Money in) so they go through the same
 * parser, preview and duplicate check as a CSV.
 *
 * If the statement prints an opening and closing balance, the transactions
 * are checked against them, so the user is told when rows may be missing.
 *
 * A long statement is read in parts, one after the other (see PdfSplitter),
 * and put back together before that check.
 */
class PdfStatementExtractor
{
    public const HEADERS = ['Date', 'Description', 'Money out', 'Money in', 'Category'];

    private const SYSTEM = <<<'PROMPT'
        You read bank, mobile-money and card statements and list the transactions in them, so they can be imported into a personal budgeting app. Accuracy matters more than anything else: the user's records will be built from your output.

        List every transaction once, in the order it appears in the statement. For each one:
        - date: the transaction date (or the posting date if that's the only one) as YYYY-MM-DD. Statements write dates in different orders; use the statement period and the other dates in the document to tell whether the day or the month comes first.
        - description: the narration or description as printed, on one line. When it wraps onto several lines, join them with spaces. Don't mix in other columns such as the reference number, value date or balance.
        - amount: the transaction amount as a positive number, without currency symbols or thousands separators.
        - direction: "out" for money leaving the account (debit, withdrawal, transfer out, purchase, fee, charge, levy, tax), "in" for money coming in (credit, deposit, transfer in, refund, reversal, salary, interest).

        Leave out everything that isn't a transaction: opening and closing balances, balance brought or carried forward, page and statement totals, summaries, and the running balance column.

        - category: when the user's categories are listed, the one that best fits the transaction, using a category of the matching kind (spending for "out" and for a refund or reversal of a purchase, income for any other "in"); null when none clearly fits. Don't guess from a transfer between the user's own accounts.

        Also give the opening and closing balance as printed (as signed numbers, or null if the statement doesn't show them) and the account's currency as an ISO 4217 code (or null if you can't tell).
        PROMPT;

    /**
     * Balances in the statement are rounded to cents; allow a few cents of
     * drift over a long statement before calling the totals a mismatch.
     */
    private const RECONCILE_TOLERANCE = 0.05;

    /** Rows from the part before that the next part is shown, to carry on from. */
    private const CARRIED_ROWS = 3;

    public function __construct(private PdfSplitter $splitter = new PdfSplitter) {}

    /**
     * Input tokens the PDF will take, from Anthropic's token counting endpoint,
     * which is free. Null when it can't be counted (Bedrock, or the API is
     * unavailable): the caller then estimates from the page count.
     */
    public function countTokens(string $pdf): ?int
    {
        if (config('services.anthropic.driver') === 'bedrock') {
            return null;
        }

        try {
            return (new Client(apiKey: config('services.anthropic.key') ?: null))->messages->countTokens(
                model: (string) config('services.anthropic.statement_model'),
                system: self::SYSTEM,
                messages: [['role' => 'user', 'content' => [
                    ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($pdf)]],
                    ['type' => 'text', 'text' => 'List the transactions in this statement.'],
                ]]],
            )->inputTokens;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array{expense?: list<string>, income?: list<string>}  $categories  the user's category names, to suggest one per row
     * @param  (callable(array{model: string, input_tokens: int, output_tokens: int}): void)|null  $onCall  told of each model call once it's answered
     * @return array{rows: list<list<string>>, reconciles: ?bool, opening_balance: ?float, currency: ?string, model: string, input_tokens: int, output_tokens: int, reads: list<array{model: string, input_tokens: int, output_tokens: int}>}
     *
     * @throws UnreadableStatement
     */
    public function extract(string $pdf, array $categories = [], ?callable $onCall = null): array
    {
        // A cheap, fast model reads the statement. If its transactions don't
        // add up to the statement's own balances, a stronger model reads it
        // again; every call made is listed in 'reads' so each is costed.
        $result = $this->readWith((string) config('services.anthropic.statement_model'), $pdf, $categories, $onCall);
        $fallback = (string) config('services.anthropic.statement_fallback_model');

        if ($result['reconciles'] === false && $fallback !== '' && $fallback !== $result['model']) {
            try {
                $second = $this->readWith($fallback, $pdf, $categories, $onCall);
            } catch (Throwable $e) {
                // The first read was paid for, so it stands, and the user is told it
                // doesn't add up. This one was paid for too if Claude answered; an
                // API error isn't billed.
                $answered = $e instanceof UnreadableStatement;
                if (! $answered) {
                    report($e);
                }
                $second = ['reads' => $answered ? $e->reads : []] + $result;
            }

            return self::withReads($second, [...$result['reads'], ...$second['reads']]);
        }

        return $result;
    }

    /**
     * @param  array{expense?: list<string>, income?: list<string>}  $categories
     * @param  (callable(array{model: string, input_tokens: int, output_tokens: int}): void)|null  $onCall
     * @return array{rows: list<list<string>>, reconciles: ?bool, opening_balance: ?float, currency: ?string, model: string, input_tokens: int, output_tokens: int, reads: list<array{model: string, input_tokens: int, output_tokens: int}>}
     */
    protected function readWith(string $model, string $pdf, array $categories, ?callable $onCall = null): array
    {
        $expense = array_values(array_unique($categories['expense'] ?? []));
        $income = array_values(array_unique($categories['income'] ?? []));
        $categoryList = '';
        if ($expense !== [] || $income !== []) {
            $categoryList = "\n\nThe user's spending categories: ".implode('; ', $expense)
                ."\nThe user's income categories: ".implode('; ', $income);
        }

        $format = ['type' => 'json_schema', 'schema' => self::schema(array_values(array_unique([...$expense, ...$income])))];

        $parts = $this->splitter->split($model, $pdf, fn (string $part) => $this->countTokens($part));
        $data = ['transactions' => [], 'opening_balance' => null, 'closing_balance' => null, 'currency' => null];
        $reads = [];
        try {
            foreach ($parts as $i => $part) {
                $message = $this->request([
                    'model' => $model,
                    'maxTokens' => 64000,
                    'system' => self::SYSTEM,
                    'messages' => [[
                        'role' => 'user',
                        'content' => [
                            ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($part)]],
                            ['type' => 'text', 'text' => 'List the transactions in this statement.'.self::partNote($i + 1, count($parts), $data).$categoryList],
                        ],
                    ]],
                    'outputConfig' => ['effort' => 'medium', 'format' => $format],
                ]);
                $reads[] = $call = ['model' => (string) $message->model, 'input_tokens' => $message->usage->inputTokens, 'output_tokens' => $message->usage->outputTokens];
                if ($onCall) {
                    $onCall($call);
                }

                $read = $this->decode($message);
                array_push($data['transactions'], ...$read['transactions']);
                $data['opening_balance'] ??= $read['opening_balance'] ?? null;
                $data['closing_balance'] = $read['closing_balance'] ?? $data['closing_balance'];
                $data['currency'] ??= $read['currency'] ?? null;
            }
            if ($data['transactions'] === []) {
                throw new UnreadableStatement('No transactions were found in this PDF. Is it a bank statement?');
            }
        } catch (UnreadableStatement $e) {
            throw $e->withReads($reads);
        } catch (Throwable $e) {
            if ($reads === []) {
                throw $e;
            }
            // The API failed part way: the parts already read were paid for.
            report($e);
            throw (new UnreadableStatement('We couldn’t read this PDF just now. Please try again in a few minutes.'))->withReads($reads);
        }

        return self::withReads([
            'rows' => $this->toRows($data['transactions'], $expense, $income),
            'reconciles' => $this->reconciles($data),
            'opening_balance' => is_numeric($data['opening_balance']) ? (float) $data['opening_balance'] : null,
            'currency' => is_string($data['currency']) ? strtoupper($data['currency']) : null,
            'model' => end($reads)['model'],
        ], $reads);
    }

    /**
     * Adds the model calls behind a result to it, so what statement reading
     * costs can be totalled.
     *
     * @param  list<array{model: string, input_tokens: int, output_tokens: int}>  $reads
     */
    private static function withReads(array $result, array $reads): array
    {
        return [
            'input_tokens' => array_sum(array_column($reads, 'input_tokens')),
            'output_tokens' => array_sum(array_column($reads, 'output_tokens')),
            'reads' => $reads,
        ] + $result;
    }

    /**
     * What a part of a long statement needs to know that its own pages don't
     * say. The period and the year are often printed on the first page only.
     *
     * @param  array{transactions: list<array<string, mixed>>, currency: ?string}  $before  what the parts before it gave
     */
    private static function partNote(int $part, int $parts, array $before): string
    {
        if ($parts === 1) {
            return '';
        }

        $note = "\n\nThe statement is long, so it is read in {$parts} parts and these pages are part {$part}. List only the transactions on these pages; there may be none."
            .' Give the opening and closing balance only where these pages print them for the whole statement, otherwise null: a balance brought or carried forward and the running balance are neither.';

        $rows = $before['transactions'];
        if ($rows === []) {
            return $note;
        }

        $note .= "\n\nThe parts before this one run from {$rows[0]['date']} to ".end($rows)['date'].($before['currency'] ? " in {$before['currency']}" : '').' and end with:';
        foreach (array_slice($rows, -self::CARRIED_ROWS) as $row) {
            $note .= "\n- {$row['date']} | {$row['description']} | {$row['direction']} | {$row['amount']}";
        }

        return $note."\nUse them to tell the year, and whether the day or the month comes first. They are already listed: if these pages start with the rest of the last one, leave it out.";
    }

    /**
     * @return array{transactions: list<array<string, mixed>>, opening_balance?: mixed, closing_balance?: mixed, currency?: mixed}
     *
     * @throws UnreadableStatement
     */
    private function decode(Message|BetaMessage $message): array
    {
        if ($message->stopReason === 'refusal') {
            throw new UnreadableStatement('This PDF could not be read. Try a CSV or Excel export from your bank instead.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new UnreadableStatement('This statement is too long to read in one go. Download a shorter period (one or two months) and upload each one.');
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $data = json_decode($text, true);
        if (! is_array($data) || ! is_array($data['transactions'] ?? null)) {
            throw new UnreadableStatement('This PDF could not be read. Try again, or use a CSV or Excel export from your bank.');
        }

        return $data;
    }

    /**
     * @param  list<array{date: string, description: string, amount: float|int, direction: string, category?: ?string}>  $transactions
     * @param  list<string>  $expense
     * @param  list<string>  $income
     * @return list<list<string>>
     */
    private function toRows(array $transactions, array $expense, array $income): array
    {
        $rows = [self::HEADERS];
        foreach ($transactions as $t) {
            $amount = number_format(abs((float) $t['amount']), 2, '.', '');
            $out = $t['direction'] === 'out';
            // A spending category on money in (or the reverse) is a wrong guess:
            // drop it. A refund is the exception: money in, filed under spending.
            $category = $t['category'] ?? null;
            $fits = $out || Transaction::looksLikeRefund((string) $t['description']) ? $expense : $income;
            $category = is_string($category) && in_array($category, $fits, true) ? $category : '';
            $rows[] = [
                (string) $t['date'],
                (string) $t['description'],
                $out ? $amount : '',
                $out ? '' : $amount,
                $category,
            ];
        }

        return $rows;
    }

    /**
     * Whether the transactions account for the change between the printed
     * opening and closing balances; null when the statement doesn't print both.
     * Card statements count the balance owed, so the sign can run either way.
     */
    private function reconciles(array $data): ?bool
    {
        $opening = $data['opening_balance'] ?? null;
        $closing = $data['closing_balance'] ?? null;
        if (! is_numeric($opening) || ! is_numeric($closing)) {
            return null;
        }

        $net = 0.0;
        foreach ($data['transactions'] as $t) {
            $net += ($t['direction'] === 'in' ? 1 : -1) * abs((float) $t['amount']);
        }
        $change = (float) $closing - (float) $opening;

        return abs($change - $net) <= self::RECONCILE_TOLERANCE
            || abs($change + $net) <= self::RECONCILE_TOLERANCE;
    }

    /**
     * Streamed, so a long statement doesn't hit an HTTP timeout while Claude
     * is still writing rows.
     *
     * @param  array<string, mixed>  $params
     */
    protected function request(array $params): Message|BetaMessage
    {
        if (config('services.anthropic.driver') === 'bedrock') {
            // Bedrock model ids carry a prefix, and Bedrock has no server-side fallback.
            $params['model'] = str_starts_with($params['model'], 'anthropic.') ? $params['model'] : 'anthropic.'.$params['model'];
            $client = new MantleClient(awsRegion: config('services.anthropic.aws_region'));
            $stream = $client->messages->createStream(...$params);
            $accumulator = MessageAccumulator::forMessages();
        } else {
            // If the model declines, the API retries on its default fallback model.
            $client = new Client(apiKey: config('services.anthropic.key') ?: null);
            $stream = $client->beta->messages->createStream(...$params, fallbacks: 'default', betas: ['server-side-fallback-2026-07-01']);
            $accumulator = MessageAccumulator::forBetaMessages();
        }

        foreach ($stream as $event) {
            $accumulator->accumulate($event);
        }

        return $accumulator->message();
    }

    /**
     * @param  list<string>  $categories  allowed category names; none means no category field
     */
    private static function schema(array $categories): array
    {
        $nullable = fn (string $type) => ['anyOf' => [['type' => $type], ['type' => 'null']]];
        $transaction = [
            'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'description' => ['type' => 'string'],
            'amount' => ['type' => 'number'],
            'direction' => ['type' => 'string', 'enum' => ['in', 'out']],
        ];
        if ($categories !== []) {
            $transaction['category'] = ['anyOf' => [['type' => 'string', 'enum' => $categories], ['type' => 'null']]];
        }

        return [
            'type' => 'object',
            'properties' => [
                'transactions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => $transaction,
                        'required' => array_keys($transaction),
                        'additionalProperties' => false,
                    ],
                ],
                'opening_balance' => $nullable('number'),
                'closing_balance' => $nullable('number'),
                'currency' => $nullable('string'),
            ],
            'required' => ['transactions', 'opening_balance', 'closing_balance', 'currency'],
            'additionalProperties' => false,
        ];
    }
}
