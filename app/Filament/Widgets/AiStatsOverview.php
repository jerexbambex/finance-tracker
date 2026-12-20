<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\ShowsAiCosts;
use App\Models\AiUsageRecord;
use App\Models\ChatTurn;
use App\Models\StatementRead;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;

/** This month's AI spend against the app-wide ceiling, tokens, and usage by feature. */
class AiStatsOverview extends StatsOverviewWidget
{
    use ShowsAiCosts;

    protected static ?int $sort = 7;

    protected ?string $heading = 'AI usage this month';

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $data = Cache::remember('admin.ai.stats', now()->addMinutes(5), function () {
            $since = now()->startOfMonth();
            $totals = AiUsageRecord::where('created_at', '>=', $since)
                ->selectRaw('count(*) as calls, count(distinct user_id) as users, coalesce(sum(cost_micros), 0) as cost, coalesce(sum(input_tokens), 0) as input, coalesce(sum(output_tokens), 0) as output, coalesce(sum(cache_read_tokens), 0) as cached')
                ->first();

            return [
                'cost' => (int) $totals->cost,
                'calls' => (int) $totals->calls,
                'users' => (int) $totals->users,
                'input' => (int) $totals->input,
                'output' => (int) $totals->output,
                'cached' => (int) $totals->cached,
                'last_month_cost' => (int) AiUsageRecord::whereBetween('created_at', [now()->subMonthNoOverflow()->startOfMonth(), $since])->sum('cost_micros'),
                'reads' => StatementRead::where('created_at', '>=', $since)->where('status', StatementRead::DONE)->count(),
                'failed_reads' => StatementRead::where('created_at', '>=', $since)->where('status', StatementRead::FAILED)->count(),
                'messages' => ChatTurn::where('created_at', '>=', $since)->count(),
                'insights' => AiUsageRecord::where('created_at', '>=', $since)->where('feature', AiUsageRecord::INSIGHTS)->count(),
                'receipts' => AiUsageRecord::where('created_at', '>=', $since)->where('feature', AiUsageRecord::RECEIPT)->where('extra_call', false)->count(),
            ];
        });

        $ceiling = config('services.anthropic.monthly_budget_usd');
        $ceilingMicros = is_numeric($ceiling) ? (float) $ceiling * 1_000_000 : null;
        // Straight-line projection from the days elapsed so far.
        $projected = $data['cost'] / max(1, now()->day) * now()->daysInMonth;

        $spend = Stat::make('AI spend', self::dollars($data['cost']))
            ->description($ceilingMicros
                ? round($data['cost'] / $ceilingMicros * 100, 1).'% of the '.self::dollars($ceilingMicros, 0).' ceiling · on track for '.self::dollars($projected)
                : 'No app-wide ceiling set · on track for '.self::dollars($projected))
            ->descriptionIcon('heroicon-m-currency-dollar')
            ->color($ceilingMicros && $projected > $ceilingMicros ? 'danger' : ($ceilingMicros && $projected > $ceilingMicros * 0.75 ? 'warning' : 'success'));

        $perUser = $data['users'] ? $data['cost'] / $data['users'] : 0;

        return [
            $spend,
            Stat::make('AI users', Number::format($data['users']))
                ->description(self::dollars($perUser, 4).' per user · last month '.self::dollars($data['last_month_cost']))
                ->descriptionIcon('heroicon-m-users')
                ->color('primary'),
            Stat::make('Tokens', Number::abbreviate($data['input'] + $data['output'], maxPrecision: 1))
                ->description(Number::abbreviate($data['input'], maxPrecision: 1).' in · '.Number::abbreviate($data['output'], maxPrecision: 1).' out · '
                    .($data['input'] ? round($data['cached'] / $data['input'] * 100) : 0).'% from cache')
                ->descriptionIcon('heroicon-m-cpu-chip')
                ->color('info'),
            Stat::make('Model calls', Number::format($data['calls']))
                ->description("{$data['messages']} messages · {$data['reads']} PDFs"
                    .($data['failed_reads'] ? " ({$data['failed_reads']} failed)" : '')
                    ." · {$data['insights']} insights · ".($data['receipts'] ?? 0).' receipts')
                ->descriptionIcon('heroicon-m-sparkles')
                ->color('gray'),
        ];
    }
}
