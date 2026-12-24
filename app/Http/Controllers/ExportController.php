<?php

namespace App\Http\Controllers;

use App\Currency;
use App\Models\GoalContribution;
use App\Models\Tag;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Spatie\LaravelPdf\Facades\Pdf;

class ExportController extends Controller
{
    /** Cap statement rows so a huge history can't exhaust memory / stall PDF rendering. */
    // DOMPDF holds the whole document in memory, so keep statement rows bounded.
    private const STATEMENT_ROW_LIMIT = 500;

    /**
     * Apply the shared transaction filters (account, category, type, date, search).
     * Columns are fully qualified so the same filters are safe to reuse on a query
     * that joins `accounts` (which also has a `type` column).
     */
    protected function applyTransactionFilters($query, Request $request)
    {
        return $query
            ->when($request->account_id, fn ($q) => $q->where('transactions.account_id', $request->account_id))
            ->when($request->category_id, fn ($q) => $q->where('transactions.category_id', $request->category_id))
            ->when($request->type, fn ($q) => $q->where('transactions.type', $request->type))
            ->when($request->currency, fn ($q) => $q->where('transactions.currency', $request->currency))
            ->when($request->date_from, fn ($q) => $q->whereDate('transactions.transaction_date', '>=', $request->date_from))
            ->when($request->date_to, fn ($q) => $q->whereDate('transactions.transaction_date', '<=', $request->date_to))
            ->when($request->search, fn ($q) => $q->where('transactions.description', 'like', '%'.$request->search.'%'));
    }

    public function transactions(Request $request)
    {
        // Stream a joined, plain-row query (no Eloquent hydration) via cursor() so the
        // export stays fast and flat-memory even for users with millions of rows.
        $query = $this->applyTransactionFilters(
            DB::table('transactions')
                ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
                ->leftJoin('categories', 'transactions.category_id', '=', 'categories.id')
                ->where('transactions.user_id', auth()->id())
                ->orderByDesc('transactions.transaction_date')
                ->select([
                    'transactions.transaction_date',
                    'transactions.type',
                    'accounts.name as account_name',
                    'categories.name as category_name',
                    'transactions.description',
                    'transactions.amount',
                    'transactions.transfer_direction',
                ]),
            $request,
        );

        $filename = 'transactions_'.now()->format('Y-m-d_His').'.csv';

        $callback = function () use ($query) {
            @set_time_limit(0);
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Date', 'Type', 'Account', 'Category', 'Description', 'Amount']);

            $i = 0;
            foreach ($query->cursor() as $row) {
                fputcsv($file, [
                    substr((string) $row->transaction_date, 0, 10),
                    ucfirst($row->type),
                    $row->account_name,
                    $row->category_name ?? 'Uncategorized',
                    $row->description,
                    // Unsigned, as the type says which way it went; an opening balance,
                    // adjustment or neutral row can go either way, so one going out is written negative.
                    (in_array($row->type, [...Transaction::BALANCE_TYPES, 'neutral'], true) && $row->transfer_direction === 'out' ? '-' : '')
                        .number_format($row->amount / 100, 2),
                ]);

                // Flush periodically so the connection stays alive on huge exports
                if (++$i % 2000 === 0) {
                    flush();
                }
            }

            fclose($file);
        };

        return Response::stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function statement(Request $request)
    {
        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $user = auth()->user();

        // Accurate income/expense totals per currency via a DB aggregate — independent
        // of the row cap below, so totals stay correct even when the list is truncated.
        $totals = [];
        $totalRows = $this->applyTransactionFilters(
            $user->transactions()->whereIn('transactions.type', ['income', ...Transaction::SPENDING_TYPES]),
            $request,
        )
            ->selectRaw('transactions.type as type, transactions.currency as currency, SUM(transactions.amount) as total')
            ->groupBy('transactions.type', 'transactions.currency')
            ->get();

        foreach ($totalRows as $row) {
            $totals[$row->currency] ??= ['income' => 0, 'expense' => 0];
            // A refund takes back spending; it isn't income.
            $kind = $row->type === 'income' ? 'income' : 'expense';
            $totals[$row->currency][$kind] += ($row->type === 'refund' ? -1 : 1) * $row->total / 100;
        }
        // Refunds can outweigh the spending listed: that's nothing spent, not less.
        foreach ($totals as $currency => $pair) {
            $totals[$currency]['expense'] = max(0, $pair['expense']);
        }

        $rowCount = $this->applyTransactionFilters($user->transactions(), $request)->count();
        $truncated = $rowCount > self::STATEMENT_ROW_LIMIT;

        $transactions = $this->applyTransactionFilters(
            $user->transactions()->with(['account', 'category'])
                ->orderBy('transactions.transaction_date')->orderBy('transactions.created_at'),
            $request,
        )->limit(self::STATEMENT_ROW_LIMIT)->get();

        $accountName = $request->account_id
            ? optional($user->accounts()->find($request->account_id))->name
            : null;

        $filename = 'transaction-statement_'.now()->format('Y-m-d_His').'.pdf';

        return Pdf::view('transactions.statement', [
            'transactions' => $transactions,
            'totals' => $totals,
            'rowCount' => $rowCount,
            'truncated' => $truncated,
            'rowLimit' => self::STATEMENT_ROW_LIMIT,
            'currencies' => collect(Currency::cases())->mapWithKeys(fn ($c) => [
                $c->value => ['symbol' => $c->symbol(), 'label' => $c->label()],
            ]),
            'dateFrom' => $request->date_from,
            'dateTo' => $request->date_to,
            'accountName' => $accountName,
            'typeFilter' => $request->type,
            'generatedAt' => now(),
        ])
            ->driver('dompdf')
            ->format('a4')
            ->inline($filename);
    }

    public function allData()
    {
        $user = auth()->user();
        $filename = 'penniepal_backup_'.now()->format('Y-m-d_His').'.json';

        $callback = function () use ($user) {
            $out = fopen('php://output', 'w');

            // Write JSON incrementally — small tables loaded at once, transactions streamed
            fwrite($out, '{');
            fwrite($out, '"exported_at":'.json_encode(now()->toIso8601String()).',');
            fwrite($out, '"user":'.json_encode(['name' => $user->name, 'email' => $user->email]).',');
            fwrite($out, '"accounts":'.json_encode($user->accounts()->get()->toArray()).',');
            fwrite($out, '"categories":'.json_encode($user->categories()->get()->toArray()).',');
            fwrite($out, '"budgets":'.json_encode($user->budgets()->with('category')->get()->toArray()).',');
            fwrite($out, '"tags":'.json_encode(Tag::where('user_id', $user->id)->get()->toArray()).',');
            fwrite($out, '"goals":'.json_encode($user->goals()->get()->toArray()).',');
            fwrite($out, '"goal_contributions":'.json_encode(GoalContribution::where('user_id', $user->id)->get()->toArray()).',');
            fwrite($out, '"recurring_transactions":'.json_encode($user->recurringTransactions()->with(['account', 'category'])->get()->toArray()).',');
            fwrite($out, '"reminders":'.json_encode($user->reminders()->with('category')->get()->toArray()).',');

            // Transactions streamed in chunks of 1000 to avoid memory exhaustion
            fwrite($out, '"transactions":[');
            $first = true;
            $user->transactions()->with(['account', 'category', 'splits', 'tags'])->lazy()->each(function ($t) use ($out, &$first) {
                if (! $first) {
                    fwrite($out, ',');
                }
                fwrite($out, json_encode($t->toArray()));
                $first = false;
            });
            fwrite($out, ']}');

            fclose($out);
        };

        return Response::stream($callback, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
