<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\AiUsageRecords\AiUsageRecordResource;
use App\Filament\Widgets\Concerns\ShowsAiCosts;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Who costs the most in AI this month, and how much of their plan's allowance that is. */
class TopAiUsers extends TableWidget
{
    use ShowsAiCosts;

    protected static ?int $sort = 9;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected static ?string $heading = 'Top AI users this month';

    public function table(Table $table): Table
    {
        $thisMonth = fn (Builder $q) => $q->where('created_at', '>=', now()->startOfMonth());

        return $table
            ->query(
                User::query()
                    ->whereHas('aiUsageRecords', $thisMonth)
                    ->withCount(['aiUsageRecords as calls' => $thisMonth])
                    ->withSum(['aiUsageRecords as tokens_in' => $thisMonth], 'input_tokens')
                    ->withSum(['aiUsageRecords as tokens_out' => $thisMonth], 'output_tokens')
                    ->withSum(['aiUsageRecords as cost' => $thisMonth], 'cost_micros')
                    ->orderByDesc('cost')
                    ->limit(10)
            )
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->description(fn (User $user) => $user->email),
                TextColumn::make('plan')->label('Plan')->state(fn (User $user) => $user->plan()->name)->badge(),
                TextColumn::make('calls')->numeric(),
                TextColumn::make('tokens_in')->label('Tokens in')->numeric(),
                TextColumn::make('tokens_out')->label('Tokens out')->numeric(),
                TextColumn::make('cost')->label('Cost')->formatStateUsing(fn ($state) => self::dollars((int) $state, 4)),
                TextColumn::make('allowance')
                    ->label('Of allowance')
                    ->state(function (User $user) {
                        $budget = $user->plan()->monthly_ai_budget_cents;

                        return $budget ? round($user->cost / ($budget * 10_000) * 100, 1).'%' : '—';
                    })
                    ->color(fn ($state) => is_string($state) && (float) $state >= 80 ? 'danger' : null),
            ])
            ->recordUrl(fn (User $user) => AiUsageRecordResource::getUrl('index', ['filters' => ['user' => ['value' => $user->id]]]));
    }
}
