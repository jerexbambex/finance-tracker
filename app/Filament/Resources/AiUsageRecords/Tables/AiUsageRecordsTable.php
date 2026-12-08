<?php

namespace App\Filament\Resources\AiUsageRecords\Tables;

use App\Models\AiUsageRecord;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AiUsageRecordsTable
{
    /** $forOneUser drops the user column and filter, for the ledger on a user's own page. */
    public static function configure(Table $table, bool $forOneUser = false): Table
    {
        $dollars = fn ($state) => '$'.number_format(((int) $state) / 1_000_000, 4);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('user.email')->label('User')->searchable()->visible(! $forOneUser),
                TextColumn::make('feature')->badge()->formatStateUsing(fn ($state) => AiUsageRecord::FEATURES[$state] ?? $state),
                TextColumn::make('model')->toggleable(),
                TextColumn::make('input_tokens')->label('Input')->numeric()->sortable()
                    ->summarize(Sum::make()->label('Input tokens')),
                TextColumn::make('cache_read_tokens')->label('From cache')->numeric()->toggleable(isToggledHiddenByDefault: true)
                    ->summarize(Sum::make()->label('From cache')),
                TextColumn::make('output_tokens')->label('Output')->numeric()->sortable()
                    ->summarize(Sum::make()->label('Output tokens')),
                TextColumn::make('cost_micros')->label('Cost')->formatStateUsing($dollars)->sortable()
                    ->summarize(Sum::make()->label('Cost')->formatStateUsing($dollars)),
            ])
            ->filters([
                SelectFilter::make('feature')->options(AiUsageRecord::FEATURES),
                SelectFilter::make('user')->relationship('user', 'email')->searchable()->visible(! $forOneUser),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->default(now()->startOfMonth()),
                        DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ]);
    }
}
