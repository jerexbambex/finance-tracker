<?php

namespace App\Services\Billing;

use App\Models\Plan;
use Laravel\Cashier\Cashier;

/**
 * Mirrors a plan's prices to Stripe after it's saved in the admin panel.
 *
 * Stripe prices can't change amount, so a changed price gets a new Stripe
 * price and the old one is archived. Existing subscribers stay on what they
 * signed up for (Stripe's rule); the old id stays in the plan's history, so
 * they keep the plan's limits.
 */
class PlanStripeSync
{
    public static function configured(): bool
    {
        return filled(config('cashier.secret'));
    }

    public function sync(Plan $plan): void
    {
        $stripe = Cashier::stripe();

        $product = ['name' => "Penniepal {$plan->name}", 'active' => $plan->is_active, 'metadata' => ['plan_id' => $plan->id]];
        if ($plan->stripe_product_id) {
            $stripe->products->update($plan->stripe_product_id, $product);
        } else {
            $plan->stripe_product_id = $stripe->products->create($product)->id;
        }

        $prices = $plan->stripe_prices ?? [];
        $history = $plan->stripe_price_history ?? [];

        foreach (Plan::CURRENCIES as $currency) {
            foreach (Plan::INTERVALS as $interval) {
                $key = "{$currency}_{$interval}";
                $amount = $plan->price($currency, $interval);
                $current = $prices[$key] ?? null;

                if ($current && $current['amount'] === $amount) {
                    continue;
                }
                if ($current) {
                    $stripe->prices->update($current['id'], ['active' => false]);
                    unset($prices[$key]);
                }
                if ($amount <= 0) {
                    continue;
                }

                $price = $stripe->prices->create([
                    'product' => $plan->stripe_product_id,
                    'currency' => $currency,
                    'unit_amount' => $amount,
                    'recurring' => ['interval' => $interval],
                    'metadata' => ['plan_id' => $plan->id],
                ]);
                $prices[$key] = ['id' => $price->id, 'amount' => $amount];
                $history[] = $price->id;
            }
        }

        $plan->stripe_prices = $prices;
        $plan->stripe_price_history = array_values(array_unique($history));
        $plan->saveQuietly();
    }
}
