<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A subscription plan, edited in the admin panel.
 *
 * Prices are in minor units (kobo, cents) per currency and interval; a paid
 * plan's prices are mirrored to Stripe by PlanStripeSync. Limits apply to PDF
 * statement reads, the only part of the app with a running cost; null means
 * unlimited.
 */
class Plan extends Model
{
    use HasUuids;

    public const CURRENCIES = ['ngn', 'usd'];

    public const INTERVALS = ['month', 'year'];

    protected $fillable = [
        'name', 'slug', 'description', 'features',
        'price_ngn_monthly', 'price_ngn_yearly', 'price_usd_monthly', 'price_usd_yearly',
        'pdf_reads_per_month', 'max_pages_per_statement', 'chat_messages_per_month', 'monthly_ai_budget_cents',
        'is_default', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'stripe_prices' => 'array',
            'stripe_price_history' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The plan everyone without a paid subscription is on. If none is marked
     * default, an unsaved plan that allows no PDF reads, so a misconfigured
     * admin can't make reads free and unlimited by accident.
     */
    public static function defaultPlan(): self
    {
        return static::where('is_default', true)->orderBy('sort_order')->first()
            ?? new static(['name' => 'Free', 'slug' => 'free', 'pdf_reads_per_month' => 0, 'monthly_ai_budget_cents' => 0]);
    }

    public static function forStripePrice(?string $priceId): ?self
    {
        return $priceId === null ? null : static::whereJsonContains('stripe_price_history', $priceId)->first();
    }

    /** Naira for users who keep their books in naira, dollars for everyone else. */
    public static function currencyFor(User $user): string
    {
        return strtoupper((string) $user->base_currency) === 'NGN' ? 'ngn' : 'usd';
    }

    public function price(string $currency, string $interval): int
    {
        return (int) $this->{'price_'.$currency.'_'.($interval === 'year' ? 'yearly' : 'monthly')};
    }

    public function stripePriceId(string $currency, string $interval): ?string
    {
        return $this->stripe_prices[$currency.'_'.$interval]['id'] ?? null;
    }

    public function isFree(): bool
    {
        foreach (self::CURRENCIES as $currency) {
            foreach (self::INTERVALS as $interval) {
                if ($this->price($currency, $interval) > 0) {
                    return false;
                }
            }
        }

        return true;
    }
}
