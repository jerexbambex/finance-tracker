<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Filament\Resources\Plans\PlanResource;
use Filament\Resources\Pages\EditRecord;

/**
 * No delete action: subscribers may still be on a plan's Stripe prices.
 * Turn "Offered to users" off instead.
 */
class EditPlan extends EditRecord
{
    use SyncsPlanToStripe;

    protected static string $resource = PlanResource::class;

    protected function afterSave(): void
    {
        $this->syncPlan($this->record);
    }
}
