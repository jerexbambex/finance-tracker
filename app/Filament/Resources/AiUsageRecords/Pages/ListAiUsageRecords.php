<?php

namespace App\Filament\Resources\AiUsageRecords\Pages;

use App\Filament\Resources\AiUsageRecords\AiUsageRecordResource;
use App\Filament\Widgets\AiSpendTrend;
use App\Filament\Widgets\AiStatsOverview;
use App\Filament\Widgets\TopAiUsers;
use Filament\Resources\Pages\ListRecords;

class ListAiUsageRecords extends ListRecords
{
    protected static string $resource = AiUsageRecordResource::class;

    protected static ?string $title = 'AI usage';

    /** The same overview as the admin dashboard, above every call. */
    protected function getHeaderWidgets(): array
    {
        return [AiStatsOverview::class, AiSpendTrend::class, TopAiUsers::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
