<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A subscription plan, edited in the admin panel.
 *
 * Prices are in minor units (kobo, cents) per currency and interval; a paid
 * plan's prices are mirrored to Stripe by PlanStripeSync. Limits apply to the
 * AI features (PDF statements, the assistant, receipt scans), the only parts
 * of the app with a running cost; null means unlimited.
 */
class Plan extends Model
{
    use HasUuids;

    public const CURRENCIES = ['ngn', 'usd'];

    public const INTERVALS = ['month', 'year'];

    protected $fillable = [
        'name', 'slug', 'description', 'features',
        'price_ngn_monthly', 'price_ngn_yearly', 'price_usd_monthly', 'price_usd_yearly',
        'pdf_reads_per_month', 'max_pages_per_statement', 'chat_messages_per_month', 'receipt_scans_per_month', 'monthly_ai_budget_cents',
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

    /**
     * The bullets on the plan card: the admin's own lines (features), then
     * the plan's limits, written from the limit columns so the card always
     * matches what the plan enforces. A null limit is unlimited; a zero one
     * is left out.
     *
     * @return list<string>
     */
    public function displayFeatures(): array
    {
        $lines = array_values(array_filter($this->features ?? [], fn ($line) => is_string($line) && trim($line) !== ''));

        $limit = fn (?int $value, string $one, string $many, string $unlimited) => match (true) {
            $value === null => $unlimited,
            $value <= 0 => null,
            default => number_format($value).' '.($value === 1 ? $one : $many),
        };

        $pdf = $limit($this->pdf_reads_per_month, 'PDF statement a month', 'PDF statements a month', 'Unlimited PDF statements');
        $pages = $pdf === null ? null : $limit($this->max_pages_per_statement, 'page', 'pages', 'Statements of any length');
        $chat = $limit($this->chat_messages_per_month, 'assistant message a month', 'assistant messages a month', 'Unlimited assistant messages');
        $receipts = $limit($this->receipt_scans_per_month, 'receipt scan a month', 'receipt scans a month', 'Unlimited receipt scans');

        if ($pages !== null && $this->max_pages_per_statement !== null) {
            $pages = 'Statements up to '.$pages;
        }

        return [...$lines, ...array_values(array_filter([$pdf, $pages, $chat, $receipts]))];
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
