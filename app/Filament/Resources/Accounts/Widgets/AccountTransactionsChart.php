<?php

namespace App\Filament\Resources\Accounts\Widgets;

use App\Models\Transaction;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AccountTransactionsChart extends ChartWidget
{
    public ?Model $record = null;

    protected ?string $heading = 'Income vs Expenses (last 6 months)';

    protected ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $labels = [];
        $income = [];
        $expense = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = now()->startOfMonth()->subMonths($i);

            $labels[] = $month->format('M Y');
            $income[] = $this->record->transactions()
                ->where('type', 'income')
                ->whereBetween('transaction_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
                ->sum('amount') / 100;
            $expense[] = max(0, $this->record->transactions()
                ->whereIn('type', Transaction::SPENDING_TYPES)
                ->whereBetween('transaction_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
                ->sum(DB::raw(Transaction::sqlSpent('')))) / 100;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Income',
                    'data' => $income,
                    'backgroundColor' => 'rgba(0, 184, 166, 0.6)',
                    'borderColor' => '#00b8a6',
                ],
                [
                    'label' => 'Expenses',
                    'data' => $expense,
                    'backgroundColor' => 'rgba(225, 29, 72, 0.6)',
                    'borderColor' => '#e11d48',
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
