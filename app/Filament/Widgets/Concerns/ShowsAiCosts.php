<?php

namespace App\Filament\Widgets\Concerns;

/** AI widgets show what the API costs us: only for admins who may see the AI usage ledger. */
trait ShowsAiCosts
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('ViewAny:AiUsageRecord');
    }

    protected static function dollars(int|float $micros, int $decimals = 2): string
    {
        return '$'.number_format($micros / 1_000_000, $decimals);
    }
}
