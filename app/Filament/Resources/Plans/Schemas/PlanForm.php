<?php

namespace App\Filament\Resources\Plans\Schemas;

use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plan')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->required()->maxLength(50)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, callable $set, $operation) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                    TextInput::make('slug')->required()->maxLength(50)->unique(ignoreRecord: true)->alphaDash(),
                    TextInput::make('description')->maxLength(255)->columnSpanFull(),
                    TagsInput::make('features')
                        ->helperText('Shown as a list on the plan card. Press Enter after each one. The PDF, page, assistant message and receipt scan limits are added from the AI limits section, so don\'t type them here.')
                        ->columnSpanFull(),
                    TextInput::make('sort_order')->numeric()->integer()->minValue(0)->default(0),
                    Toggle::make('is_active')->label('Offered to users')->default(true),
                    Toggle::make('is_default')
                        ->label('Default plan')
                        ->helperText('Everyone without a paid subscription is on this plan. Keep exactly one.'),
                ]),

            Section::make('Prices')
                ->description('Changing a price creates a new price in Stripe. Current subscribers keep the price they signed up with. Leave a price at 0 to not offer it.')
                ->columns(2)
                ->schema([
                    self::money('price_ngn_monthly', 'Naira per month', '₦'),
                    self::money('price_ngn_yearly', 'Naira per year', '₦'),
                    self::money('price_usd_monthly', 'Dollars per month', '$'),
                    self::money('price_usd_yearly', 'Dollars per year', '$'),
                ]),

            Section::make('AI limits')
                ->description('Per calendar month. Leave empty for unlimited. CSV and Excel imports are always unlimited.')
                ->columns(3)
                ->schema([
                    TextInput::make('pdf_reads_per_month')->label('Statements per month')->numeric()->integer()->minValue(0),
                    TextInput::make('max_pages_per_statement')->label('Max pages per statement')->numeric()->integer()->minValue(1),
                    TextInput::make('chat_messages_per_month')->label('Assistant messages per month')->numeric()->integer()->minValue(0),
                    TextInput::make('receipt_scans_per_month')->label('Receipt scans per month')->numeric()->integer()->minValue(0),
                    self::money('monthly_ai_budget_cents', 'Monthly AI allowance per user (US$)', '$')
                        ->required(false)
                        ->default(null)
                        ->helperText('What one user’s AI use (PDF statements, assistant, insights, receipt scans) may cost us per month, at API prices. Users see it as “AI usage” in their plan; see Billing → AI usage for actual tokens and cost.'),
                ]),
        ]);
    }

    /** Stored in minor units (kobo, cents), edited in whole currency. */
    private static function money(string $field, string $label, string $prefix): TextInput
    {
        return TextInput::make($field)
            ->label($label)
            ->prefix($prefix)
            ->numeric()
            ->minValue(0)
            ->step(0.01)
            ->required()
            ->default(0)
            ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
            ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round(((float) $state) * 100));
    }
}
