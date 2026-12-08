<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Filament\Resources\Plans\PlanResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePlan extends CreateRecord
{
    use SyncsPlanToStripe;

    protected static string $resource = PlanResource::class;

    protected function afterCreate(): void
    {
        $this->syncPlan($this->record);
    }
}
