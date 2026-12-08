<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Filament\Resources\AiUsageRecords\Tables\AiUsageRecordsTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** The user's AI calls and what they cost; read-only, like the ledger itself. */
class AiUsageRecordsRelationManager extends RelationManager
{
    protected static string $relationship = 'aiUsageRecords';

    protected static ?string $title = 'AI usage';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return AiUsageRecordsTable::configure($table, forOneUser: true);
    }
}
