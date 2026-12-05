<?php

namespace App\Http\Controllers;

use App\Currency;
use App\Models\Transaction;
use App\Support\Percentages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class ReportsController extends Controller
{
    public function index(Request $request)
    {
        [$startDate, $endDate] = $this->resolveRange($request);

        return Inertia::render('reports/Index', [
            ...$this->buildReportData(auth()->user(), $startDate, $endDate),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencies' => $this->currencyMeta(),
        ]);
    }

    public function pdf(Request $request)
    {
        [$startDate, $endDate] = $this->resolveRange($request);

        $data = $this->buildReportData(auth()->user(), $startDate, $endDate);

        $filename = 'financial-report_'.$startDate.'_to_'.$endDate.'.pdf';

        return Pdf::view('reports.pdf', [
            ...$data,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencies' => $this->currencyMeta(),
            'generatedAt' => now(),
        ])
            ->driver('dompdf')
            ->format('a4')
            ->inline($filename);
    }

    /**
     * Resolve and clamp the requested date range (defaults to the current month).
     *
     * @return array{0:string,1:string}
     */
    protected function resolveRange(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $startDate = $validated['start_date'] ?? now()->startOfMonth()->toDateString();
        $endDate = $validated['end_date'] ?? now()->endOfMonth()->toDateString();

        return [$startDate, $endDate];
    }

    protected function currencyMeta()
    {
        return collect(Currency::cases())->mapWithKeys(fn ($c) => [
            $c->value => ['symbol' => $c->symbol(), 'label' => $c->label()],
        ]);
    }

    /**
     * Build the full report dataset for a user over a date range.
     */
    protected function buildReportData($user, string $startDate, string $endDate): array
    {
        // Load expense transactions once for reuse (account spending below)
        $expenseTransactions = $user->transactions()
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->with(['category', 'account'])
            ->get();

        // Category spending — split-aware (split parents expanded into their parts)
        $spendRows = Transaction::spendByCategory($user->id, $startDate, $endDate);
        // Shares of each currency's spending, adding up to exactly 100%.
        $percentages = [];
        foreach ($spendRows->groupBy('currency', preserveKeys: true) as $rows) {
            $percentages += Percentages::of($rows->map(fn ($row) => (float) $row->amount)->all());
        }

        $categorySpending = $spendRows->map(fn ($row, $index) => [
            'category' => $row->name,
            'amount' => $row->amount,
            'count' => $row->count,
            'percentage' => $percentages[$index],
            'currency' => $row->currency,
        ])->sortByDesc('amount')->values();

        // Monthly trends (last 12 months) — one query instead of 12
        $monthlyRaw = $user->transactions()
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('transactions.transaction_date', '>=', now()->startOfMonth()->subMonths(11))
            ->whereIn('transactions.type', ['income', 'expense'])
            // SUBSTR(date, 1, 7) -> 'YYYY-MM' is portable across MySQL and SQLite.
            ->selectRaw('transactions.type, accounts.currency, SUBSTR(transactions.transaction_date, 1, 7) as ym, SUM(transactions.amount) as total')
            ->groupBy('transactions.type', 'accounts.currency', 'ym')
            ->get()
            ->groupBy('ym');

        $monthlyTrends = collect();
        for ($i = 11; $i >= 0; $i--) {
            $date = now()->startOfMonth()->subMonths($i);
            $key = $date->year.'-'.str_pad($date->month, 2, '0', STR_PAD_LEFT);
            $rows = $monthlyRaw->get($key, collect());

            $income = [];
            $expense = [];
            foreach ($rows as $row) {
                if ($row->type === 'income') {
                    $income[$row->currency] = ($income[$row->currency] ?? 0) + $row->total / 100;
                } else {
                    $expense[$row->currency] = ($expense[$row->currency] ?? 0) + $row->total / 100;
                }
            }

            $net = [];
            foreach (array_unique(array_merge(array_keys($income), array_keys($expense))) as $cur) {
                $net[$cur] = ($income[$cur] ?? 0) - ($expense[$cur] ?? 0);
            }

            $monthlyTrends->push([
                'month' => $date->format('M Y'),
                'income' => $income,
                'expense' => $expense,
                'net' => $net,
            ]);
        }

        // Totals by currency for the selected date range
        $totalIncomeByCurrency = $user->transactions()
            ->where('transactions.type', 'income')
            ->whereBetween('transactions.transaction_date', [$startDate, $endDate])
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->selectRaw('accounts.currency, SUM(transactions.amount) as total')
            ->groupBy('accounts.currency')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->currency => $r->total / 100]);

        $totalExpenseByCurrency = $user->transactions()
            ->where('transactions.type', 'expense')
            ->whereBetween('transactions.transaction_date', [$startDate, $endDate])
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->selectRaw('accounts.currency, SUM(transactions.amount) as total')
            ->groupBy('accounts.currency')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->currency => $r->total / 100]);

        $days = max(1, now()->parse($startDate)->diffInDays(now()->parse($endDate)) + 1);
        $avgDailySpendingByCurrency = $totalExpenseByCurrency->map(fn ($total) => $total / $days);

        // Spending by account (each account has one currency)
        $accountSpending = $expenseTransactions
            ->groupBy('account_id')
            ->map(function ($txns) {
                $account = $txns->first()->account;

                return [
                    'account' => $account?->name ?? 'Unknown',
                    'amount' => $txns->sum('amount'),
                    'currency' => $account?->currency ?? 'USD',
                ];
            })
            ->sortByDesc('amount')
            ->values();

        // Year-over-year — one query instead of 24
        $currentYear = now()->year;
        $previousYear = $currentYear - 1;

        $yoyRaw = $user->transactions()
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('transactions.transaction_date', '>=', "{$previousYear}-01-01")
            ->where('transactions.transaction_date', '<=', "{$currentYear}-12-31")
            ->where('transactions.type', 'expense')
            ->selectRaw('SUBSTR(transactions.transaction_date, 1, 7) as ym, accounts.currency, SUM(transactions.amount) as total')
            ->groupBy('ym', 'accounts.currency')
            ->get()
            ->groupBy('ym');

        $yoyComparison = collect();
        for ($month = 1; $month <= 12; $month++) {
            $currentAmounts = collect($yoyRaw->get(sprintf('%d-%02d', $currentYear, $month), collect()))
                ->mapWithKeys(fn ($r) => [$r->currency => $r->total / 100]);

            $previousAmounts = collect($yoyRaw->get(sprintf('%d-%02d', $previousYear, $month), collect()))
                ->mapWithKeys(fn ($r) => [$r->currency => $r->total / 100]);

            $change = collect($currentAmounts->keys())->merge($previousAmounts->keys())->unique()
                ->mapWithKeys(function ($cur) use ($currentAmounts, $previousAmounts) {
                    $curr = $currentAmounts[$cur] ?? 0;
                    $prev = $previousAmounts[$cur] ?? 0;

                    return [$cur => $prev > 0 ? (($curr - $prev) / $prev) * 100 : 0];
                })->all();

            $yoyComparison->push([
                'month' => date('M', mktime(0, 0, 0, $month, 1)),
                'currentYear' => $currentAmounts->all(),
                'previousYear' => $previousAmounts->all(),
                'change' => $change,
            ]);
        }

        return [
            'categorySpending' => $categorySpending,
            'monthlyTrends' => $monthlyTrends,
            'totalIncomeByCurrency' => $totalIncomeByCurrency,
            'totalExpenseByCurrency' => $totalExpenseByCurrency,
            'avgDailySpendingByCurrency' => $avgDailySpendingByCurrency,
            'accountSpending' => $accountSpending,
            'yoyComparison' => $yoyComparison,
        ];
    }
}
