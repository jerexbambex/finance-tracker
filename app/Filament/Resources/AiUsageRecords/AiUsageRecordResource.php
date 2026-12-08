<?php

namespace App\Filament\Resources\AiUsageRecords;

use App\Filament\Resources\AiUsageRecords\Pages\ListAiUsageRecords;
use App\Filament\Resources\AiUsageRecords\Tables\AiUsageRecordsTable;
use App\Models\AiUsageRecord;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Read-only: every AI model call, its tokens and cost, by user and feature. */
class AiUsageRecordResource extends Resource
{
    protected static ?string $model = AiUsageRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static UnitEnum|string|null $navigationGroup = 'Billing';

    protected static ?string $navigationLabel = 'AI usage';

    protected static ?string $modelLabel = 'AI call';

    protected static ?string $breadcrumb = 'AI usage';

    public static function table(Table $table): Table
    {
        return AiUsageRecordsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListAiUsageRecords::route('/')];
    }
}
