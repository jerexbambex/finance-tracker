<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\ShowsAiCosts;
use App\Models\AiUsageRecord;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Cache;

/** Daily AI cost for the last 30 days, stacked by feature. */
class AiSpendTrend extends ChartWidget
{
    use ShowsAiCosts;

    protected ?string $heading = 'AI cost per day (last 30 days, US$)';

    protected ?string $maxHeight = '280px';

    protected ?string $pollingInterval = null;

    protected static ?int $sort = 8;

    protected int|string|array $columnSpan = 'full';

    private const COLORS = [
        AiUsageRecord::STATEMENT => '#f59e0b',
        AiUsageRecord::ASSISTANT => '#10b981',
        AiUsageRecord::INSIGHTS => '#6366f1',
        AiUsageRecord::RECEIPT => '#ec4899',
    ];

    protected function getData(): array
    {
        $keys = [];
        $labels = [];
        for ($i = 29; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $keys[] = $day->toDateString();
            $labels[] = $day->format('M j');
        }

        $rows = Cache::remember('admin.ai.trend', now()->addMinutes(5), fn () => AiUsageRecord::query()
            ->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('DATE(created_at) as day, feature, SUM(cost_micros) as cost')
            ->groupBy('day', 'feature')
            ->get()
            ->groupBy('feature')
            ->map(fn ($days) => $days->pluck('cost', 'day'))
            ->all());

        $datasets = [];
        foreach (AiUsageRecord::FEATURES as $feature => $label) {
            $datasets[] = [
                'label' => $label,
                'data' => array_map(fn ($key) => round(((int) ($rows[$feature][$key] ?? 0)) / 1_000_000, 4), $keys),
                'backgroundColor' => self::COLORS[$feature],
                'borderColor' => self::COLORS[$feature],
                'stack' => 'cost',
            ];
        }

        return ['datasets' => $datasets, 'labels' => $labels];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true, 'beginAtZero' => true]],
        ];
    }
}
