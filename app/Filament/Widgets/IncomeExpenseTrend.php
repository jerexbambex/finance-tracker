<?php

namespace App\Filament\Widgets;

use App\Currency;
use App\Models\Transaction;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Cache;

class IncomeExpenseTrend extends ChartWidget
{
    protected ?string $heading = 'Income vs Expenses (last 6 months)';

    protected ?string $maxHeight = '280px';

    protected ?string $pollingInterval = null;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    /**
     * Currency selector — amounts of different currencies must never be summed
     * together, so the trend is always scoped to a single currency. Sourced from
     * the enum (no DB query — a DISTINCT over all accounts is expensive at scale).
     */
    protected function getFilters(): ?array
    {
        return collect(Currency::cases())
            ->mapWithKeys(fn ($c) => [$c->value => $c->label()])
            ->all();
    }

    protected function getData(): array
    {
        $currency = $this->filter ?? Currency::cases()[0]->value;

        // Build the 6 month buckets up front
        $labels = [];
        $keys = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->startOfMonth()->subMonths($i);
            $labels[] = $month->format('M Y');
            $keys[] = $month->format('Y-m');
        }
        $start = now()->startOfMonth()->subMonths(5);

        // One grouped query, filtering on the transactions.currency column directly
        // (no join to accounts). Cached briefly — admin trend needn't be real-time.
        $rows = Cache::remember(
            "admin.trend.v3.{$currency}",
            now()->addMinutes(5),
            fn () => Transaction::query()
                ->where('currency', $currency)
                ->whereIn('type', ['income', ...Transaction::SPENDING_TYPES])
                ->where('transaction_date', '>=', $start->toDateString())
                // SUBSTR(date, 1, 7) -> 'YYYY-MM' is portable across MySQL and SQLite.
                // Refunds are counted with spending (taken off it), not as their own type.
                ->selectRaw("SUBSTR(transaction_date, 1, 7) as ym, CASE WHEN type = 'income' THEN 'income' ELSE 'expense' END as kind, SUM(".Transaction::sqlSpent('').') as total')
                ->groupBy('ym', 'kind')
                ->get(),
        );

        $income = array_fill(0, 6, 0);
        $expense = array_fill(0, 6, 0);
        $indexByKey = array_flip($keys);

        foreach ($rows as $row) {
            $key = $row->ym;
            if (! isset($indexByKey[$key])) {
                continue;
            }
            $i = $indexByKey[$key];
            if ($row->kind === 'income') {
                $income[$i] = $row->total / 100;
            } else {
                $expense[$i] = max(0, $row->total / 100);
            }
        }

        return [
            'datasets' => [
                [
                    'label' => 'Income',
                    'data' => $income,
                    'backgroundColor' => 'rgba(0, 184, 166, 0.15)',
                    'borderColor' => '#00b8a6',
                    'fill' => true,
                    'tension' => 0.4,
                ],
                [
                    'label' => 'Expenses',
                    'data' => $expense,
                    'backgroundColor' => 'rgba(225, 29, 72, 0.1)',
                    'borderColor' => '#e11d48',
                    'fill' => true,
                    'tension' => 0.4,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
