<?php

namespace App\Services\Statements;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetAlerts;
use App\Services\CsvTransactionParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Statement import in two steps, for the web page and the mobile API:
 * preview() reads the file, proposes a column mapping and shows exactly how
 * rows will be saved; import() saves them. Both use the same reader and
 * parser, so the preview can't disagree with the result.
 *
 * CSV and Excel files are read on the spot. A PDF is read by Claude on the
 * queue: until its rows are ready both answer ['status' => 'processing'].
 *
 * Options (all optional; anything left out falls back to the parser's guess):
 * has_header, mapping (field => column index), date_order,
 * positive_is_expense, auto_categorize (default true), password, retry,
 * add_opening_balance, adjust_balance (both default false).
 *
 * A PDF statement prints the balance the account started the period with,
 * and imported rows only move the balance. So the preview compares the two
 * (opening_balance):
 * - an account with no history can start from it: the import books it as an
 *   "opening" transaction when asked to (add_opening_balance);
 * - an account with history should already hold it. When it doesn't (a
 *   skipped statement, a hand-entered duplicate, a misread row), the gap is
 *   shown, and the import books a "Balance adjustment" when asked to
 *   (adjust_balance).
 * Both are dated the day before the statement's first row, so a later
 * preview of the same statement counts them and doesn't offer them again.
 */
class StatementImport
{
    private const PREVIEW_ROWS = 15;

    public function __construct(
        private CsvTransactionParser $parser,
        private StatementReader $reader,
        private ImportCategorizer $categorizer,
        private BudgetAlerts $alerts,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function preview(User $user, UploadedFile $file, ?Account $account, array $options): array
    {
        $statement = $this->read($user, $file, $options);
        if ($statement['status'] === 'processing') {
            return ['status' => 'processing'];
        }
        $rows = $statement['rows'];

        $guess = $this->parser->guess($rows);
        $settings = $this->settings($options, $guess);

        $dataRows = $settings['has_header'] ? array_slice($rows, 1) : $rows;
        $lineOffset = $statement['skipped'] + ($settings['has_header'] ? 2 : 1);
        $parsed = [];
        foreach ($dataRows as $i => $row) {
            $parsed[] = ['line' => $i + $lineOffset] + $this->parser->parseRow($row, $settings['mapping'], $settings['date_order'], $settings['positive_is_expense']);
        }

        if ($account) {
            $parsed = $this->markDuplicates($account, $parsed);
        }
        $valid = count(array_filter($parsed, fn ($r) => $r['ok']));
        $duplicates = count(array_filter($parsed, fn ($r) => $r['duplicate'] ?? false));

        // Only the rows shown get a suggested category; the import works out the rest.
        $shown = $this->withCategories(
            array_slice($parsed, 0, self::PREVIEW_ROWS),
            $user,
            fileCategoryIsSuggestion: $statement['source'] === 'pdf',
            autoCategorize: (bool) ($options['auto_categorize'] ?? true),
        );

        return [
            'status' => 'ready',
            'source' => $statement['source'],
            // PDFs only: whether the rows add up to the statement's printed balances.
            'reconciles' => $statement['reconciles'] ?? null,
            // PDFs only: the printed opening balance, checked against the account's.
            'opening_balance' => $this->openingBalance($statement, $parsed, $account),
            'statement_currency' => $statement['currency'] ?? null,
            'columns' => $settings['has_header']
                ? $rows[0]
                : array_map(fn ($i) => 'Column '.($i + 1), array_keys($rows[0])),
            'guess' => $guess,
            'settings' => $settings,
            'rows' => $shown,
            'summary' => [
                'total' => count($parsed),
                'valid' => $valid - $duplicates,
                'invalid' => count($parsed) - $valid,
                'duplicates' => $duplicates,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{status: 'processing'}|array{status: 'imported', imported: int, skipped: int, categorized: int, opening_balance: ?float, balance_adjustment: ?float, errors: list<string>}
     *
     * @throws ValidationException
     */
    public function import(User $user, UploadedFile $file, Account $account, array $options): array
    {
        abort_unless($account->user_id === $user->id, 404);

        $statement = $this->read($user, $file, $options);
        if ($statement['status'] === 'processing') {
            return ['status' => 'processing'];
        }
        $rows = $statement['rows'];
        $settings = $this->settings($options, $this->parser->guess($rows));
        $autoCategorize = (bool) ($options['auto_categorize'] ?? true);

        $dataRows = $settings['has_header'] ? array_slice($rows, 1) : $rows;
        $lineOffset = $statement['skipped'] + ($settings['has_header'] ? 2 : 1);

        $parsed = [];
        $errors = [];
        foreach ($dataRows as $i => $row) {
            $result = $this->parser->parseRow($row, $settings['mapping'], $settings['date_order'], $settings['positive_is_expense']);
            if ($result['ok']) {
                $parsed[] = $result;
            } else {
                $errors[] = 'Row '.($i + $lineOffset).': '.$result['error'];
            }
        }

        $parsed = $this->markDuplicates($account, $parsed);
        // Worked out before any row is saved: the rows themselves would count as history.
        $check = $this->openingBalance($statement, $parsed, $account);
        $opening = ($options['add_opening_balance'] ?? false) && $check && $check['can_add'] ? $check : null;
        $adjustment = ($options['adjust_balance'] ?? false) && $check && ($check['difference'] ?? 0.0) != 0.0 ? $check : null;
        $categories = [];
        $imported = 0;
        $skipped = 0;
        $categorized = 0;
        $created = [];

        // A PDF's category column holds Claude's suggestions, not the bank's: the
        // user's own history comes first, and no new categories are created from it.
        $fileCategoryIsSuggestion = $statement['source'] === 'pdf';

        DB::transaction(function () use ($parsed, $account, $user, $opening, $adjustment, $autoCategorize, $fileCategoryIsSuggestion, &$categories, &$imported, &$skipped, &$categorized, &$created) {
            if ($opening) {
                Transaction::create([
                    'user_id' => $user->id,
                    'account_id' => $account->id,
                    'type' => 'opening',
                    'amount' => $opening['amount'],
                    'description' => 'Opening balance',
                    'transaction_date' => $opening['date'],
                    'currency' => $account->currency,
                ]);
            }

            if ($adjustment) {
                // Uncategorized income or spending: the gap is money the app never saw move.
                Transaction::create([
                    'user_id' => $user->id,
                    'account_id' => $account->id,
                    'type' => $adjustment['difference'] > 0 ? 'income' : 'expense',
                    'amount' => abs($adjustment['difference']),
                    'description' => 'Balance adjustment',
                    'notes' => "So the balance matches the statement's opening balance of {$adjustment['amount']}.",
                    'transaction_date' => $adjustment['date'],
                    'currency' => $account->currency,
                ]);
            }

            foreach ($parsed as $row) {
                if ($row['duplicate']) {
                    $skipped++;

                    continue;
                }

                $categoryId = null;
                if ($row['category'] !== null && ! $fileCategoryIsSuggestion) {
                    $categoryId = $categories[$row['type'].'|'.mb_strtolower($row['category'])]
                        ??= $this->resolveCategory($user->id, $row['category'], $row['type']);
                } elseif ($autoCategorize) {
                    $categoryId = $this->categorizer->suggest($user, $row['description'], $row['type'], $fileCategoryIsSuggestion ? $row['category'] : null)['category_id'] ?? null;
                    $categorized += $categoryId !== null ? 1 : 0;
                }

                Transaction::create([
                    'user_id' => $user->id,
                    'account_id' => $account->id,
                    'category_id' => $categoryId,
                    'type' => $row['type'],
                    'amount' => $row['amount'],
                    'description' => $row['description'],
                    'transaction_date' => $row['date'],
                    'currency' => $account->currency,
                ]);
                $created[] = ['category_id' => $categoryId, 'date' => $row['date'], 'type' => $row['type']];
                $imported++;
            }
        });

        // One pass over the budgets this import touched, after everything is saved.
        $this->alerts->checkMany($user, array_map(fn ($row) => [$row['category_id'], $row['date']], array_filter($created, fn ($row) => $row['type'] === 'expense')));

        return [
            'status' => 'imported',
            'imported' => $imported,
            'skipped' => $skipped,
            'categorized' => $categorized,
            'opening_balance' => $opening ? $opening['amount'] : null,
            'balance_adjustment' => $adjustment ? $adjustment['difference'] : null,
            'errors' => $errors,
        ];
    }

    /**
     * The statement's printed opening balance, checked against the account;
     * null when the statement doesn't print one or has no readable rows.
     * Dated the day before the statement's first row.
     *
     * - can_add: the account has no opening transaction and nothing dated
     *   before the statement, so it can start from this balance (only above
     *   zero). Null when no account was chosen.
     * - account_balance / difference: when the account has transactions dated
     *   before the statement, its balance on that date and how far the statement is from it
     *   (statement minus account). Null otherwise.
     *
     * Card accounts get none of it: their statements print what is owed,
     * which can't be compared with the account's balance. Nor does a
     * statement in another currency than the account.
     *
     * @param  array<string, mixed>  $statement
     * @param  list<array<string, mixed>>  $parsed
     * @return array{amount: float, date: string, can_add: ?bool, account_balance: ?float, difference: ?float}|null
     */
    private function openingBalance(array $statement, array $parsed, ?Account $account): ?array
    {
        $amount = $statement['opening_balance'] ?? null;
        $dates = array_column(array_filter($parsed, fn ($r) => $r['ok']), 'date');
        if (! is_numeric($amount) || $dates === []) {
            return null;
        }

        $amount = round((float) $amount, 2);
        $date = Carbon::parse(min($dates))->subDay()->toDateString();
        $result = ['amount' => $amount, 'date' => $date, 'can_add' => null, 'account_balance' => null, 'difference' => null];

        if ($account === null) {
            return $result;
        }
        $currency = $statement['currency'] ?? null;
        if ($account->type === 'credit_card' || ($currency !== null && $currency !== $account->currency)) {
            return [...$result, 'can_add' => false];
        }

        $hasHistory = $account->transactions()->where('transaction_date', '<', min($dates).' 00:00:00')->exists();
        if (! $hasHistory) {
            // An opening balance booked later (an account created with today's
            // balance) already starts the account: nothing to add or compare.
            $hasOpening = $account->transactions()->where('type', 'opening')->exists();

            return [...$result, 'can_add' => ! $hasOpening && $amount > 0];
        }

        $balance = $account->balanceBefore(min($dates));

        return [...$result, 'can_add' => false, 'account_balance' => $balance, 'difference' => round($amount - $balance, 2)];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{status: 'processing'}|array{status: 'ready', source: string, rows: list<list<string>>, skipped: int, reconciles?: ?bool, currency?: ?string}
     */
    private function read(User $user, UploadedFile $file, array $options): array
    {
        try {
            $statement = $this->reader->read($file, $user, $options['password'] ?? null, (bool) ($options['retry'] ?? false));
        } catch (UnreadableStatement $e) {
            throw ValidationException::withMessages(array_filter([
                'file' => $e->getMessage(),
                // Lets the client ask for the PDF's password instead of just showing an error.
                'password' => in_array($e->reason, ['password_required', 'password_incorrect'], true) ? $e->reason : null,
                // A plan limit: the client links to the plans.
                'plan' => in_array($e->reason, ['plan_pages', 'plan_reads', 'plan_budget'], true) ? $e->reason : null,
            ]));
        }

        if ($statement['status'] === 'ready' && $statement['rows'] === []) {
            throw ValidationException::withMessages(['file' => 'The file has no rows.']);
        }

        return $statement;
    }

    /**
     * Adds to each readable row the category it will be saved with, and where
     * that came from: the file's own column, or a suggestion (the user's
     * history, the PDF read, or a keyword). One query for all the names.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withCategories(array $rows, User $user, bool $fileCategoryIsSuggestion, bool $autoCategorize): array
    {
        $rows = array_map(function ($row) use ($user, $fileCategoryIsSuggestion, $autoCategorize) {
            if (! $row['ok']) {
                return $row;
            }
            if ($row['category'] !== null && ! $fileCategoryIsSuggestion) {
                return $row + ['category_source' => 'file'];
            }
            $suggestion = $autoCategorize
                ? $this->categorizer->suggest($user, $row['description'], $row['type'], $fileCategoryIsSuggestion ? $row['category'] : null)
                : null;

            return ['category' => null, 'category_id' => $suggestion['category_id'] ?? null, 'category_source' => $suggestion['source'] ?? null] + $row;
        }, $rows);

        $names = Category::whereIn('id', array_filter(array_column($rows, 'category_id')))->pluck('name', 'id');

        return array_map(function ($row) use ($names) {
            if (isset($row['category_id'])) {
                $row['category'] = $names[$row['category_id']] ?? null;
            }
            unset($row['category_id']);

            return $row;
        }, $rows);
    }

    /**
     * The user's choices, falling back to the parser's guess for anything not sent.
     *
     * @param  array<string, mixed>  $options
     * @return array{has_header: bool, mapping: array<string, int|null>, date_order: string, positive_is_expense: bool}
     */
    private function settings(array $options, array $guess): array
    {
        $mapping = $guess['mapping'];
        $mapped = array_key_exists('mapping', $options) && $options['mapping'] !== null;
        if ($mapped) {
            $sent = (array) $options['mapping'];
            foreach (CsvTransactionParser::FIELDS as $field) {
                $value = $sent[$field] ?? null;
                $mapping[$field] = $value === null || $value === '' ? null : (int) $value;
            }
        }

        $missing = [];
        foreach (['date', 'description'] as $field) {
            if ($mapping[$field] === null) {
                $missing[] = $field;
            }
        }
        if ($mapping['amount'] === null && $mapping['debit'] === null && $mapping['credit'] === null) {
            $missing[] = 'amount (or debit/credit)';
        }
        if ($missing !== [] && $mapped) {
            throw ValidationException::withMessages(['mapping' => 'Choose a column for: '.implode(', ', $missing).'.']);
        }

        return [
            'has_header' => isset($options['has_header']) ? (bool) $options['has_header'] : $guess['has_header'],
            'mapping' => $mapping,
            'date_order' => $options['date_order'] ?? $guess['date_order'],
            'positive_is_expense' => (bool) ($options['positive_is_expense'] ?? false),
        ];
    }

    /**
     * Reuse a matching category (the user's own or a default) before creating one.
     */
    private function resolveCategory(string $userId, string $name, string $type): string
    {
        $existing = Category::where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id'))
            ->where('type', $type)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->orderByDesc('is_active')
            ->orderByRaw('user_id IS NULL') // prefer the user's own
            ->first();

        return $existing->id ?? Category::create([
            'user_id' => $userId,
            'name' => $name,
            'type' => $type,
            'is_active' => true,
        ])->id;
    }

    /**
     * How many of each (type, date, amount, description) the account already
     * has, loaded with one query over the file's date range.
     *
     * @param  list<array{date: string, amount: float, type: string, description: string}>  $rows
     * @return array<string, int>
     */
    private function existingCounts(Account $account, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $dates = array_column($rows, 'date');

        return Transaction::where('account_id', $account->id)
            ->whereBetween('transaction_date', [min($dates).' 00:00:00', max($dates).' 23:59:59'])
            ->toBase()
            ->get(['type', 'transaction_date', 'amount', 'description'])
            ->countBy(fn ($t) => $this->dedupeKey($t->type, substr((string) $t->transaction_date, 0, 10), $t->amount / 100, (string) $t->description))
            ->all();
    }

    /**
     * Flag each readable row that is already in the account.
     *
     * The Nth identical row in the file is a duplicate only if the account
     * already had N of them before this import, so two identical coffees on
     * the same day are both kept the first time round.
     *
     * @template T of array
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    private function markDuplicates(Account $account, array $rows): array
    {
        $existing = $this->existingCounts($account, array_values(array_filter($rows, fn ($r) => $r['ok'])));
        $seen = [];

        return array_map(function ($row) use ($existing, &$seen) {
            if (! $row['ok']) {
                return $row;
            }
            $key = $this->dedupeKey($row['type'], $row['date'], $row['amount'], $row['description']);
            $seen[$key] = ($seen[$key] ?? 0) + 1;

            return $row + ['duplicate' => $seen[$key] <= ($existing[$key] ?? 0)];
        }, $rows);
    }

    private function dedupeKey(string $type, string $date, float $amount, string $description): string
    {
        return implode('|', [$type, $date, (int) round($amount * 100), mb_strtolower(trim($description))]);
    }
}
