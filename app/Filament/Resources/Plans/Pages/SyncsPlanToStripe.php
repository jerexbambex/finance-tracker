<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Models\Plan;
use App\Services\Billing\PlanStripeSync;
use Filament\Notifications\Notification;
use Throwable;

/**
 * After a plan is saved: make it the only default if it was marked so, and
 * mirror its prices to Stripe.
 */
trait SyncsPlanToStripe
{
    protected function syncPlan(Plan $plan): void
    {
        if ($plan->is_default) {
            Plan::whereKeyNot($plan->getKey())->where('is_default', true)->update(['is_default' => false]);
        }

        if (! PlanStripeSync::configured()) {
            if (! $plan->isFree()) {
                Notification::make()->warning()
                    ->title('Saved, but not in Stripe')
                    ->body('Set STRIPE_SECRET to let users buy this plan.')
                    ->send();
            }

            return;
        }

        try {
            app(PlanStripeSync::class)->sync($plan);
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()
                ->title('Saved, but Stripe sync failed')
                ->body($e->getMessage())
                ->persistent()
                ->send();
        }
    }
}
