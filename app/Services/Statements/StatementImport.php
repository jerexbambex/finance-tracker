<?php

namespace App\Services\Statements;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetAlerts;
use App\Services\CsvTransactionParser;
use App\Services\Income\MoneyInReview;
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
 * add_opening_balance, adjust_balance, move_opening, import_bill_payments
 * (default false), confirm_income (default false), money_in.
 *
 * With confirm_income, money in only counts as income once the user says it
 * is (see MoneyInReview): the preview lists who sent it in `money_in`, the
 * import takes the answers in the money_in option (key => answer), and what
 * isn't answered for is saved as neutral, `unconfirmed`. Without it, for
 * clients that don't ask, every credit is income as before.
 *
 * Rows already in the account are skipped (duplicate), and so are rows that
 * look like a bill payment already recorded there (bill_payment: same type
 * and amount within 3 days of one a schedule recorded, or one recorded as a
 * bill's payment): the bank's row and the recorded payment are the same
 * money. import_bill_payments imports those anyway. Both are shown in the
 * preview, so nothing is dropped without the user seeing it.
 *
 * Imported rows only move an account's balance, so the preview also checks
 * the balance the rows will start from:
 * - opening_balance (PDFs, which print it): an account with no history can
 *   start from the statement's opening balance (add_opening_balance); an
 *   account with history should already hold it, and a gap (a skipped
 *   statement, a hand-entered duplicate, a misread row) can be booked as a
 *   balance adjustment (adjust_balance). Both are dated the day before the
 *   statement's first row, so a later preview counts them and doesn't
 *   offer them again.
 * - opening_shift (any file): an account opened with the balance it had on
 *   a day already counts every earlier transaction. Rows from before that
 *   day would be counted twice, so the opening balance can be moved back
 *   before them and reduced by what they add up to (move_opening), which
 *   keeps the balance on that day, and so today's, unchanged.
 * The import works these out again under a lock on the account, so two
 * imports at once can't both book them.
 */
class StatementImport
{
    private const PREVIEW_ROWS = 15;

    /** How far from a recorded bill payment a statement row can fall and still be it. */
    private const BILL_PAYMENT_DAYS = 3;

    public function __construct(
        private CsvTransactionParser $parser,
        private StatementReader $reader,
        private ImportCategorizer $categorizer,
        private BudgetAlerts $alerts,
        private MoneyInReview $moneyIn,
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

        if ($statement['source'] !== 'pdf') {
            $parsed = $this->unfitRefundCategoriesDropped($user, $parsed);
        }
        if ($account) {
            $parsed = $this->markDuplicates($account, $parsed);
            $parsed = $this->markBillPayments($account, $parsed, (bool) ($options['import_bill_payments'] ?? false));
        }
        $valid = count(array_filter($parsed, fn ($r) => $r['ok']));
        // Skipped rows: duplicates, and bill payments unless they're imported.
        $skipped = count(array_filter($parsed, fn ($r) => $r['duplicate'] ?? false));
        $billPayments = count(array_filter($parsed, fn ($r) => isset($r['bill_payment'])));

        // Worked out from the rows as they are; only then are credits re-typed.
        $openingBalance = $this->openingBalance($statement, $parsed, $account);
        $openingShift = $account ? $this->openingShift($account, $parsed, $statement['opening_balance'] ?? null) : null;
        $moneyIn = null;
        if ($options['confirm_income'] ?? false) {
            $moneyIn = $this->moneyIn->groups($user, $parsed, $options['money_in'] ?? []);
            $parsed = $this->moneyIn->apply($parsed, $moneyIn);
        }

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
            'opening_balance' => $openingBalance,
            // Any file: whether the rows reach back before the account's opening balance.
            'opening_shift' => $openingShift ? array_diff_key($openingShift, ['transaction' => true]) : null,
            // With confirm_income: the money in, by sender, to ask what it is.
            'money_in' => $moneyIn,
            'statement_currency' => $statement['currency'] ?? null,
            'columns' => $settings['has_header']
                ? $rows[0]
                : array_map(fn ($i) => 'Column '.($i + 1), array_keys($rows[0])),
            'guess' => $guess,
            'settings' => $settings,
            'rows' => $shown,
            'summary' => [
                'total' => count($parsed),
                'valid' => $valid - $skipped,
                'invalid' => count($parsed) - $valid,
                'duplicates' => count(array_filter($parsed, fn ($r) => ($r['duplicate'] ?? false) && ! isset($r['bill_payment']))),
                'bill_payments' => $billPayments,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{status: 'processing'}|array{status: 'imported', imported: int, skipped: int, categorized: int, unconfirmed: int, opening_balance: ?float, balance_adjustment: ?float, opening_moved: ?array{date: string, amount: float}, errors: list<string>}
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
                $parsed[] = ['line' => $i + $lineOffset] + $result;
            } else {
                $errors[] = 'Row '.($i + $lineOffset).': '.$result['error'];
            }
        }

        // A PDF's category column holds Claude's suggestions, not the bank's: the
        // user's own history comes first, and no new categories are created from it.
        $fileCategoryIsSuggestion = $statement['source'] === 'pdf';
        if (! $fileCategoryIsSuggestion) {
            $parsed = $this->unfitRefundCategoriesDropped($user, $parsed);
        }

        $result = DB::transaction(function () use ($parsed, $statement, $account, $user, $options, $autoCategorize, $fileCategoryIsSuggestion) {
            // Everything below reads the account's transactions and then adds to
            // them: the lock makes a second import of the same file wait, then
            // see this one's rows as duplicates and its balances as booked.
            Account::whereKey($account->id)->lockForUpdate()->first();

            $parsed = $this->markDuplicates($account, $parsed);
            $parsed = $this->markBillPayments($account, $parsed, (bool) ($options['import_bill_payments'] ?? false));
            // Worked out before any row is saved: the rows themselves would count as history.
            $check = $this->openingBalance($statement, $parsed, $account);
            $opening = ($options['add_opening_balance'] ?? false) && $check && $check['can_add'] ? $check : null;
            $adjustment = ($options['adjust_balance'] ?? false) && $check && ($check['difference'] ?? 0.0) != 0.0 ? $check : null;
            $shift = ($options['move_opening'] ?? false) ? $this->openingShift($account, $parsed, $statement['opening_balance'] ?? null) : null;

            if ($opening) {
                $this->bookBalance($user, $account, 'opening', $opening['amount'], $opening['date'], 'Opening balance');
            }
            if ($adjustment) {
                $this->bookBalance($user, $account, 'adjustment', $adjustment['difference'], $adjustment['date'], 'Balance adjustment',
                    "So the balance matches the statement's opening balance of {$adjustment['amount']} on {$adjustment['date']}.");
            }
            if ($shift) {
                $this->moveOpening($shift);
            }

            if ($options['confirm_income'] ?? false) {
                $groups = $this->moneyIn->groups($user, $parsed, $options['money_in'] ?? []);
                $parsed = $this->moneyIn->apply($parsed, $groups);
                $this->moneyIn->remember($user, array_column(
                    array_filter($groups, fn ($g) => $g['source'] === 'sent' && ! str_starts_with($g['key'], 'line:')), 'answer', 'key',
                ));
            }

            $categories = [];
            $imported = 0;
            $skipped = 0;
            $categorized = 0;
            $created = [];
            foreach ($parsed as $row) {
                if ($row['duplicate']) {
                    $skipped++;

                    continue;
                }

                $categoryId = null;
                if ($row['category'] !== null && ! $fileCategoryIsSuggestion) {
                    // A refund goes back to a spending category.
                    $categoryType = Transaction::categoryTypeFor($row['type']);
                    $categoryId = $categories[$categoryType.'|'.mb_strtolower($row['category'])]
                        ??= $this->resolveCategory($user->id, $row['category'], $categoryType);
                } elseif ($autoCategorize && $row['type'] !== 'neutral') {
                    $categoryId = $this->categorizer->suggest($user, $row['description'], $row['type'], $fileCategoryIsSuggestion ? $row['category'] : null)['category_id'] ?? null;
                    $categorized += $categoryId !== null ? 1 : 0;
                }

                Transaction::create([
                    'user_id' => $user->id,
                    'account_id' => $account->id,
                    'category_id' => $categoryId,
                    'type' => $row['type'],
                    'transfer_direction' => $row['type'] === 'neutral' ? 'in' : null,
                    'neutral_kind' => $row['neutral_kind'] ?? null,
                    'amount' => $row['amount'],
                    'description' => $row['description'],
                    'transaction_date' => $row['date'],
                    'currency' => $account->currency,
                ]);
                $created[] = ['category_id' => $categoryId, 'date' => $row['date'], 'type' => $row['type']];
                $imported++;
            }

            return [
                'imported' => $imported,
                'skipped' => $skipped,
                // Of those skipped, the rows already recorded as bill payments.
                'bill_payments' => count(array_filter($parsed, fn ($r) => ($r['duplicate'] ?? false) && isset($r['bill_payment']))),
                'categorized' => $categorized,
                // Money in saved without counting as income, until the user says what it is.
                'unconfirmed' => count(array_filter($parsed, fn ($r) => ! $r['duplicate'] && ($r['neutral_kind'] ?? null) === Transaction::UNCONFIRMED)),
                'created' => $created,
                'opening_balance' => $opening ? $opening['amount'] : null,
                'balance_adjustment' => $adjustment ? $adjustment['difference'] : null,
                'opening_moved' => $shift ? ['date' => $shift['new_date'], 'amount' => $shift['new_amount']] : null,
            ];
        });
        $created = $result['created'];

        // One pass over the budgets this import touched, after everything is saved.
        $this->alerts->checkMany($user, array_map(fn ($row) => [$row['category_id'], $row['date']], array_filter($created, fn ($row) => $row['type'] === 'expense')));

        unset($result['created']);

        return ['status' => 'imported', ...$result, 'errors' => $errors];
    }

    /**
     * Books an opening balance or adjustment. Amounts are stored unsigned:
     * a negative one (an overdrawn opening, a downward correction) is booked
     * 'out', which Transaction::signedBalanceDelta subtracts.
     */
    private function bookBalance(User $user, Account $account, string $type, float $amount, string $date, string $description, ?string $notes = null): void
    {
        Transaction::create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'type' => $type,
            'transfer_direction' => $amount < 0 ? 'out' : null,
            'amount' => abs($amount),
            'description' => $description,
            'notes' => $notes,
            'transaction_date' => $date,
            'currency' => $account->currency,
        ]);
    }

    /**
     * Moves the account's opening balance back before the rows being
     * imported, reduced by what they add up to. Deleted when that leaves
     * nothing: the rows alone then explain the balance.
     *
     * @param  array{transaction: Transaction, new_date: string, new_amount: float}  $shift
     */
    private function moveOpening(array $shift): void
    {
        $opening = $shift['transaction'];
        if ($shift['new_amount'] == 0.0) {
            $opening->delete();

            return;
        }

        $opening->update([
            'amount' => abs($shift['new_amount']),
            'transfer_direction' => $shift['new_amount'] < 0 ? 'out' : null,
            'transaction_date' => $shift['new_date'],
        ]);
    }

    /**
     * Whether the rows to import reach back before the account's opening
     * balance; null when they don't.
     *
     * An opening balance is the balance at the end of its date, so it
     * already counts every transaction up to then, and rows from then would
     * be counted twice. Offered only when the opening balance starts the
     * account (nothing else is dated before it): then moving it back to the
     * day before the earliest row, less what the rows before it add up to,
     * keeps the balance on its date, and every balance after, as it was.
     *
     * matches_statement: whether the moved opening balance equals the
     * statement's printed one (PDFs; null otherwise). When it doesn't, rows
     * between the statement and the opening balance haven't been imported.
     *
     * @param  list<array<string, mixed>>  $parsed  rows marked with markDuplicates
     * @return array{transaction: Transaction, date: string, amount: float, new_date: string, new_amount: float, rows: int, matches_statement: ?bool}|null
     */
    private function openingShift(Account $account, array $parsed, mixed $printedOpening): ?array
    {
        $opening = $account->openingTransaction();
        if ($opening === null) {
            return null;
        }
        $openingDate = $opening->transaction_date->toDateString();

        // An opening balance is the balance at the end of its day (a moved one
        // is dated the day before the rows it now precedes), so rows on that
        // day are already in it too.
        $before = array_values(array_filter($parsed, fn ($r) => $r['ok'] && ! ($r['duplicate'] ?? false) && $r['date'] <= $openingDate));
        if ($before === []) {
            return null;
        }
        if ($account->transactions()->whereKeyNot($opening->id)->where('transaction_date', '<', $openingDate.' 00:00:00')->exists()) {
            return null;
        }

        $netCents = 0;
        foreach ($before as $row) {
            $netCents += Transaction::signedBalanceDelta($row['type'], null, (int) round($row['amount'] * 100));
        }
        $currentCents = Transaction::signedBalanceDelta('opening', $opening->transfer_direction, (int) $opening->getRawOriginal('amount'));
        $newAmount = round(($currentCents - $netCents) / 100, 2);

        return [
            'transaction' => $opening,
            'date' => $openingDate,
            'amount' => round($currentCents / 100, 2),
            'new_date' => Carbon::parse(min(array_column($before, 'date')))->subDay()->toDateString(),
            'new_amount' => $newAmount,
            'rows' => count($before),
            'matches_statement' => is_numeric($printedOpening) ? abs(round((float) $printedOpening, 2) - $newAmount) < 0.005 : null,
        ];
    }

    /**
     * The statement's printed opening balance, checked against the account;
     * null when the statement doesn't print one or has no readable rows.
     * Dated the day before the statement's first row.
     *
     * - can_add: the account has no opening transaction and nothing dated
     *   before the statement, so it can start from this balance (overdrawn
     *   included). Null when no account was chosen.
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

            return [...$result, 'can_add' => ! $hasOpening && $amount != 0.0];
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
            $suggestion = $autoCategorize && $row['type'] !== 'neutral'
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
     * A file's category on a refund names where the money came from: kept only
     * when it is one of the user's spending categories. Anything else ("Income",
     * "Refunds", "Salary") would make a stray spending category, so the row is
     * left to the categorizer instead.
     *
     * @template T of array
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    private function unfitRefundCategoriesDropped(User $user, array $rows): array
    {
        $fits = [];

        return array_map(function ($row) use ($user, &$fits) {
            if (! ($row['ok'] ?? false) || $row['type'] !== 'refund' || $row['category'] === null) {
                return $row;
            }
            $name = mb_strtolower($row['category']);
            $fits[$name] ??= $this->findCategory($user->id, $row['category'], 'expense') !== null;

            return $fits[$name] ? $row : ['category' => null] + $row;
        }, $rows);
    }

    private function findCategory(string $userId, string $name, string $type): ?string
    {
        return Category::where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id'))
            ->where('type', $type)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->orderByDesc('is_active')
            ->orderByRaw('user_id IS NULL') // prefer the user's own
            ->value('id');
    }

    /**
     * Reuse a matching category (the user's own or a default) before creating one.
     */
    private function resolveCategory(string $userId, string $name, string $type): string
    {
        return $this->findCategory($userId, $name, $type) ?? Category::create([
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
            ->get(['type', 'transfer_direction', 'transaction_date', 'amount', 'description'])
            ->countBy(fn ($t) => $this->dedupeKey($t->type, substr((string) $t->transaction_date, 0, 10), $t->amount / 100, (string) $t->description, $t->transfer_direction))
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

    /**
     * Flag each row that looks like a bill payment already in the account:
     * one a recurring schedule recorded ("Netflix (Auto)", dated the day it
     * ran) or one recorded as a bill's payment, of the same type and amount
     * within 3 days. Bank narrations rarely match the bill's name, so the
     * amount and the date decide. Each payment matches one row, the closest.
     * A flagged row is skipped like a duplicate unless $importThem.
     *
     * @template T of array
     *
     * @param  list<T>  $rows  rows marked with markDuplicates
     * @return list<T>
     */
    private function markBillPayments(Account $account, array $rows, bool $importThem): array
    {
        $open = array_filter($rows, fn ($r) => $r['ok'] && ! ($r['duplicate'] ?? false));
        if ($open === []) {
            return $rows;
        }
        $dates = array_column($open, 'date');
        // A payment that is one of this file's own rows (imported before, then
        // recorded as the bill's) is that row's duplicate, not another row's.
        $fileKeys = array_flip(array_map(
            fn ($r) => $this->dedupeKey($r['type'], $r['date'], $r['amount'], $r['description']),
            array_values(array_filter($rows, fn ($r) => $r['ok'])),
        ));

        $payments = Transaction::where('account_id', $account->id)
            ->where(fn ($q) => $q->whereNotNull('reminder_id')->orWhereNotNull('recurring_transaction_id')->orWhere('is_recurring', true))
            ->whereBetween('transaction_date', [
                Carbon::parse(min($dates))->subDays(self::BILL_PAYMENT_DAYS)->toDateString().' 00:00:00',
                Carbon::parse(max($dates))->addDays(self::BILL_PAYMENT_DAYS)->toDateString().' 23:59:59',
            ])
            ->get(['id', 'type', 'amount', 'description', 'transaction_date'])
            ->reject(fn (Transaction $t) => isset($fileKeys[$this->dedupeKey($t->type, $t->transaction_date->toDateString(), (float) $t->amount, (string) $t->description)]));
        if ($payments->isEmpty()) {
            return $rows;
        }

        $used = [];

        return array_map(function ($row) use ($payments, &$used, $importThem) {
            if (! $row['ok'] || ($row['duplicate'] ?? false)) {
                return $row;
            }
            $day = Carbon::parse($row['date'])->startOfDay();
            $cents = (int) round($row['amount'] * 100);
            $match = $payments
                ->filter(fn (Transaction $t) => ! isset($used[$t->id])
                    && $t->type === $row['type']
                    && (int) round($t->amount * 100) === $cents
                    && abs($t->transaction_date->copy()->startOfDay()->diffInDays($day)) <= self::BILL_PAYMENT_DAYS)
                ->sortBy(fn (Transaction $t) => abs($t->transaction_date->copy()->startOfDay()->diffInDays($day)))
                ->first();
            if ($match === null) {
                return $row;
            }
            $used[$match->id] = true;

            return array_merge($row, [
                'duplicate' => ! $importThem,
                'bill_payment' => ['description' => $match->description, 'date' => $match->transaction_date->toDateString()],
            ]);
        }, $rows);
    }

    private function dedupeKey(string $type, string $date, float $amount, string $description, ?string $direction = null): string
    {
        // Income and refund are both money in: a row imported as income before
        // refunds existed (or re-typed since) is still the same row.
        // So is a neutral one, by its direction: the bank's row doesn't know what the user said it was.
        $type = match ($type) {
            'refund' => 'income',
            'neutral' => $direction === 'out' ? 'expense' : 'income',
            default => $type,
        };

        return implode('|', [$type, $date, (int) round($amount * 100), mb_strtolower(trim($description))]);
    }
}
