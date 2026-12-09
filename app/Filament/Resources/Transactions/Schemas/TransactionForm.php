<?php

namespace App\Filament\Resources\Transactions\Schemas;

use App\Models\Transaction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class TransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->relationship('user', 'name')
                    ->required()
                    ->searchable()
                    ->preload(),
                Select::make('account_id')
                    ->label('Account')
                    ->required()
                    ->relationship('account', 'name')
                    ->searchable()
                    ->preload(),
                Select::make('type')
                    ->required()
                    ->options(fn (?Transaction $record) => [
                        'income' => 'Income',
                        'expense' => 'Expense',
                        'refund' => 'Refund',
                        'transfer' => 'Transfer',
                        // Shown only on the rows that have them: they're booked by the app, not chosen here.
                        ...(in_array($record?->type, Transaction::BALANCE_TYPES, true)
                            ? ['opening' => 'Opening balance', 'adjustment' => 'Balance adjustment']
                            : []),
                    ])
                    // An opening balance or adjustment keeps its type: as income or spending it would change meaning.
                    ->disabled(fn (?Transaction $record) => in_array($record?->type, Transaction::BALANCE_TYPES, true))
                    ->reactive(),
                Select::make('category_id')
                    ->label('Category')
                    ->relationship('category', 'name', fn ($query, $get) => $query->where('type', $get('type'))
                        ->where('is_active', true)
                    )
                    ->searchable()
                    ->preload(),
                TextInput::make('amount')
                    ->required()
                    ->numeric()
                    ->prefix('$')
                    ->step(0.01),
                Textarea::make('description')
                    ->required()
                    ->rows(2)
                    ->columnSpanFull(),
                DatePicker::make('transaction_date')
                    ->required()
                    ->default(now()),
                Textarea::make('notes')
                    ->rows(2)
                    ->columnSpanFull(),
                Toggle::make('is_recurring')
                    ->default(false),
            ]);
    }
}
