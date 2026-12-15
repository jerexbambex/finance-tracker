<?php

namespace App\Filament\Resources\Plans\Tables;

use App\Models\Plan;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlansTable
{
    public static function configure(Table $table): Table
    {
        $money = fn (string $symbol) => fn ($state) => $state ? $symbol.number_format($state / 100, 2) : '—';
        $limit = fn ($state) => $state === null ? 'Unlimited' : (string) $state;

        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (Plan $plan) => $plan->slug),
                TextColumn::make('price_ngn_monthly')->label('₦ / month')->formatStateUsing($money('₦')),
                TextColumn::make('price_usd_monthly')->label('$ / month')->formatStateUsing($money('$')),
                TextColumn::make('pdf_reads_per_month')->label('Statements / month')->formatStateUsing($limit)->placeholder('Unlimited'),
                TextColumn::make('chat_messages_per_month')->label('Assistant / month')->formatStateUsing($limit)->placeholder('Unlimited'),
                TextColumn::make('receipt_scans_per_month')->label('Receipts / month')->formatStateUsing($limit)->placeholder('Unlimited'),
                TextColumn::make('max_pages_per_statement')->label('Max pages')->formatStateUsing($limit)->placeholder('Unlimited'),
                TextColumn::make('monthly_ai_budget_cents')->label('AI cap / user')->formatStateUsing($money('$'))->placeholder('None'),
                IconColumn::make('is_default')->label('Default')->boolean(),
                IconColumn::make('is_active')->label('Offered')->boolean(),
                TextColumn::make('stripe_product_id')->label('Stripe')->placeholder('Not synced')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([EditAction::make()]);
    }
}
