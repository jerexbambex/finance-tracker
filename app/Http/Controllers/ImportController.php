<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Services\AiUsage;
use App\Services\CsvTransactionParser;
use App\Services\Statements\StatementImport;
use App\Services\Statements\StatementReader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The statement import page. The work happens in StatementImport, which the
 * mobile API shares: preview() answers 202 while a PDF is still being read
 * on the queue, and the page polls.
 */
class ImportController extends Controller
{
    private const MAX_ERRORS_SHOWN = 20;

    public function __construct(private StatementImport $statements) {}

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

    public function preview(Request $request)
    {
        $this->validateRequest($request, accountRequired: false);

        $preview = $this->statements->preview(
            $request->user(),
            $request->file('file'),
            $request->filled('account_id') ? $this->ownedAccount($request) : null,
            $this->options($request),
        );

        return response()->json($preview, $preview['status'] === 'processing' ? 202 : 200);
    }

    public function import(Request $request)
    {
        $this->validateRequest($request, accountRequired: true);

        $result = $this->statements->import($request->user(), $request->file('file'), $this->ownedAccount($request), $this->options($request));

        if ($result['status'] === 'processing') {
            throw ValidationException::withMessages(['file' => 'This statement is still being read. Wait for the preview, then import.']);
        }

        ['imported' => $imported, 'skipped' => $skipped, 'categorized' => $categorized, 'opening_balance' => $opening, 'balance_adjustment' => $adjustment, 'opening_moved' => $moved, 'errors' => $errors] = $result;

        $message = "Imported {$imported} transaction".($imported !== 1 ? 's' : '');
        if ($opening !== null) {
            $message .= ' and the opening balance';
        }
        if ($adjustment !== null) {
            $message .= ' and a balance adjustment';
        }
        if ($moved !== null) {
            $message .= ' and moved the opening balance back';
        }
        if ($categorized > 0) {
            $message .= " ({$categorized} auto-categorized)";
        }
        $billPayments = $result['bill_payments'] ?? 0;
        if ($skipped - $billPayments > 0) {
            $message .= ', skipped '.($skipped - $billPayments).' already imported';
        }
        if ($billPayments > 0) {
            $message .= ", skipped {$billPayments} already recorded as ".($billPayments === 1 ? 'a bill' : 'bills');
        }
        if ($errors !== []) {
            $message .= ', '.count($errors).' row'.(count($errors) !== 1 ? 's' : '').' could not be read';
        }

        return to_route('import.index')
            ->with($imported > 0 || $opening !== null || $adjustment !== null || $moved !== null || $errors === [] ? 'success' : 'error', $message)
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
            'add_opening_balance' => 'sometimes|boolean',
            'adjust_balance' => 'sometimes|boolean',
            'move_opening' => 'sometimes|boolean',
            'import_bill_payments' => 'sometimes|boolean',
            'mapping' => 'sometimes|array',
            'mapping.*' => 'nullable|integer|min:0',
        ]);
    }

    /**
     * The choices the page sent; anything left out falls back to the parser's guess.
     *
     * @return array<string, mixed>
     */
    private function options(Request $request): array
    {
        return array_filter([
            'has_header' => $request->has('has_header') ? $request->boolean('has_header') : null,
            'mapping' => $request->has('mapping') ? (array) $request->input('mapping') : null,
            'date_order' => $request->input('date_order'),
            'positive_is_expense' => $request->boolean('positive_is_expense'),
            'auto_categorize' => $request->boolean('auto_categorize', true),
            'add_opening_balance' => $request->boolean('add_opening_balance'),
            'adjust_balance' => $request->boolean('adjust_balance'),
            'move_opening' => $request->boolean('move_opening'),
            'import_bill_payments' => $request->boolean('import_bill_payments'),
            'password' => $request->input('password'),
            'retry' => $request->boolean('retry'),
        ], fn ($value) => $value !== null);
    }

    private function ownedAccount(Request $request): Account
    {
        return Account::where('id', $request->input('account_id'))
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }
}
