<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetAlerts;
use App\Services\CsvTransactionParser;
use App\Services\Statements\AiUsage;
use App\Services\Statements\ImportCategorizer;
use App\Services\Statements\StatementReader;
use App\Services\Statements\UnreadableStatement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Statement import in two steps: preview() reads the file, proposes a column
 * mapping and shows exactly how rows will be saved; import() saves them.
 * Both use the same reader and parser, so the preview can't disagree with
 * the result.
 *
 * CSV and Excel files are read on the spot. A PDF is read by Claude on the
 * queue: preview() answers 202 until its rows are ready, and the page polls.
 */
class ImportController extends Controller
{
    private const PREVIEW_ROWS = 15;

    private const MAX_ERRORS_SHOWN = 20;

    public function __construct(private CsvTransactionParser $parser, private StatementReader $reader) {}

    public function index(Request $request, AiUsage $usage)
    {
        return Inertia::render('import/Index', [
            'accounts' => $request->user()->accounts()->where('is_active', true)->get(['id', 'name', 'currency']),
            'importErrors' => $request->session()->get('importErrors', []),
            // Preselects the account when arriving from an account's page.
            'selectedAccountId' => $request->query('account_id'),
            // PDF statements included in the user's plan this month.
            'pdfUsage' => $usage->summary($request->user()),
        ]);
    }

    public function preview(Request $request, ImportCategorizer $categorizer)
    {
        $this->validateRequest($request, accountRequired: false);
        $statement = $this->readStatement($request);
        if ($statement['status'] === 'processing') {
            return response()->json(['status' => 'processing'], 202);
        }
        $rows = $statement['rows'];

        $guess = $this->parser->guess($rows);
        $settings = $this->settings($request, $guess);
        $account = $request->filled('account_id') ? $this->ownedAccount($request) : null;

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
            $request->user(),
            $categorizer,
            fileCategoryIsSuggestion: $statement['source'] === 'pdf',
            autoCategorize: $request->boolean('auto_categorize', true),
        );

        return response()->json([
            'status' => 'ready',
            'source' => $statement['source'],
            // PDFs only: whether the rows add up to the statement's printed balances.
            'reconciles' => $statement['reconciles'] ?? null,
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
        ]);
    }

    public function import(Request $request, ImportCategorizer $categorizer, BudgetAlerts $alerts)
    {
        $this->validateRequest($request, accountRequired: true);
        $account = $this->ownedAccount($request);
        $user = $request->user();

        $statement = $this->readStatement($request);
        if ($statement['status'] === 'processing') {
            throw ValidationException::withMessages(['file' => 'This statement is still being read. Wait for the preview, then import.']);
        }
        $rows = $statement['rows'];
        $settings = $this->settings($request, $this->parser->guess($rows));
        $autoCategorize = $request->boolean('auto_categorize', true);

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
        $categories = [];
        $imported = 0;
        $skipped = 0;
        $categorized = 0;
        $created = [];

        // A PDF's category column holds Claude's suggestions, not the bank's: the
        // user's own history comes first, and no new categories are created from it.
        $fileCategoryIsSuggestion = $statement['source'] === 'pdf';

        DB::transaction(function () use ($parsed, $account, $user, $categorizer, $autoCategorize, $fileCategoryIsSuggestion, &$categories, &$imported, &$skipped, &$categorized, &$created) {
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
                    $categoryId = $categorizer->suggest($user, $row['description'], $row['type'], $fileCategoryIsSuggestion ? $row['category'] : null)['category_id'] ?? null;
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
        $alerts->checkMany($user, array_map(fn ($row) => [$row['category_id'], $row['date']], array_filter($created, fn ($row) => $row['type'] === 'expense')));

        $message = "Imported {$imported} transaction".($imported !== 1 ? 's' : '');
        if ($categorized > 0) {
            $message .= " ({$categorized} auto-categorized)";
        }
        if ($skipped > 0) {
            $message .= ", skipped {$skipped} already imported";
        }
        if ($errors !== []) {
            $message .= ', '.count($errors).' row'.(count($errors) !== 1 ? 's' : '').' could not be read';
        }

        return to_route('import.index')
            ->with($imported > 0 || $errors === [] ? 'success' : 'error', $message)
            ->with('importErrors', array_slice($errors, 0, self::MAX_ERRORS_SHOWN));
    }

    private function validateRequest(Request $request, bool $accountRequired): void
    {
        $request->validate([
            // By extension, not sniffed type: some banks' ".xls" files are HTML
            // and CSVs sniff as plain text. The readers check the contents.
            'file' => ['required', 'file', 'extensions:'.implode(',', StatementReader::EXTENSIONS), 'max:10240'],
            'password' => 'nullable|string|max:255',
            'retry' => 'sometimes|boolean',
            'account_id' => [$accountRequired ? 'required' : 'nullable', 'string'],
            'has_header' => 'sometimes|boolean',
            'date_order' => ['sometimes', Rule::in(CsvTransactionParser::DATE_ORDERS)],
            'positive_is_expense' => 'sometimes|boolean',
            'auto_categorize' => 'sometimes|boolean',
            'mapping' => 'sometimes|array',
            'mapping.*' => 'nullable|integer|min:0',
        ]);
    }

    /**
     * @return array{status: 'processing'}|array{status: 'ready', source: string, rows: list<list<string>>, skipped: int, reconciles?: ?bool}
     */
    private function readStatement(Request $request): array
    {
        try {
            $statement = $this->reader->read($request->file('file'), $request->user(), $request->input('password'), $request->boolean('retry'));
        } catch (UnreadableStatement $e) {
            throw ValidationException::withMessages(array_filter([
                'file' => $e->getMessage(),
                // Lets the page ask for the PDF's password instead of just showing an error.
                'password' => in_array($e->reason, ['password_required', 'password_incorrect'], true) ? $e->reason : null,
                // A plan limit: the page links to the plans.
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
    private function withCategories(array $rows, User $user, ImportCategorizer $categorizer, bool $fileCategoryIsSuggestion, bool $autoCategorize): array
    {
        $rows = array_map(function ($row) use ($user, $categorizer, $fileCategoryIsSuggestion, $autoCategorize) {
            if (! $row['ok']) {
                return $row;
            }
            if ($row['category'] !== null && ! $fileCategoryIsSuggestion) {
                return $row + ['category_source' => 'file'];
            }
            $suggestion = $autoCategorize
                ? $categorizer->suggest($user, $row['description'], $row['type'], $fileCategoryIsSuggestion ? $row['category'] : null)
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
     * @return array{has_header: bool, mapping: array<string, int|null>, date_order: string, positive_is_expense: bool}
     */
    private function settings(Request $request, array $guess): array
    {
        $mapping = $guess['mapping'];
        if ($request->has('mapping')) {
            $sent = (array) $request->input('mapping');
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
        if ($missing !== [] && $request->has('mapping')) {
            throw ValidationException::withMessages(['mapping' => 'Choose a column for: '.implode(', ', $missing).'.']);
        }

        return [
            'has_header' => $request->has('has_header') ? $request->boolean('has_header') : $guess['has_header'],
            'mapping' => $mapping,
            'date_order' => $request->input('date_order', $guess['date_order']),
            'positive_is_expense' => $request->boolean('positive_is_expense'),
        ];
    }

    private function ownedAccount(Request $request): Account
    {
        return Account::where('id', $request->input('account_id'))
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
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
