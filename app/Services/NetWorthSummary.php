<?php

namespace App\Services;

use App\Models\User;

/**
 * Net worth over time for the web page and the mobile API: a trend from the
 * nightly snapshots, converted to the user's base currency, the change over
 * the range, and each active account's balance.
 */
class NetWorthSummary
{
    /** Days of history that can be shown. */
    public const RANGES = [30, 90, 365];

    public function __construct(private NetWorthReconstructor $reconstructor, private CurrencyConverter $converter) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, int $range = 90): array
    {
        // First visit ever: nothing to chart yet. Reconstruct once from the
        // ledger so there's an immediate trend instead of an empty page
        // waiting on tonight's cron. Every visit after this is cheap — it
        // just reads what the nightly snapshot already wrote.
        if ($user->netWorthSnapshots()->doesntExist()) {
            $this->reconstructor->backfill($user, 365);
        }

        $range = in_array($range, self::RANGES, true) ? $range : 90;

        $base = $user->base_currency ?: 'USD';

        $snapshots = $user->netWorthSnapshots()
            ->where('date', '>=', now()->subDays($range)->toDateString())
            ->orderBy('date')
            ->get()
            ->groupBy(fn ($snapshot) => $snapshot->date->toDateString());

        $excludedCurrencies = [];

        $trend = $snapshots->map(function ($rows, $date) use ($base, &$excludedCurrencies) {
            $byCurrency = $rows->pluck('balance', 'currency')->all();
            ['total' => $total, 'excluded' => $excluded] = $this->converter->sumTo($byCurrency, $base);
            $excludedCurrencies = [...$excludedCurrencies, ...$excluded];

            return ['date' => $date, 'netWorth' => round($total, 2)];
        })->values()->sortBy('date')->values();

        $latestRows = $snapshots->last();
        $currentByCurrency = $latestRows ? $latestRows->pluck('balance', 'currency')->all() : [];
        ['total' => $currentTotal, 'excluded' => $currentExcluded] = $this->converter->sumTo($currentByCurrency, $base);

        $first = $trend->first();
        $changeAmount = $first ? $currentTotal - $first['netWorth'] : 0;
        $changePercent = $first && $first['netWorth'] != 0
            ? ($changeAmount / abs($first['netWorth'])) * 100
            : null;

        // Live balances per account, converted to the base currency where a
        // rate exists (null otherwise, never a guess).
        $accounts = $user->accounts()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'currency', 'balance'])
            ->map(fn ($account) => [
                'id' => $account->id,
                'name' => $account->name,
                'type' => $account->type,
                'currency' => $account->currency,
                'balance' => (float) $account->balance,
                'converted' => ($c = $this->converter->convert((float) $account->balance, $account->currency, $base)) !== null
                    ? round($c, 2)
                    : null,
            ])
            ->values();

        return [
            'accounts' => $accounts,
            'trend' => $trend,
            'currentTotal' => round($currentTotal, 2),
            'currentByCurrency' => $currentByCurrency,
            'baseCurrency' => $base,
            'excludedCurrencies' => array_values(array_unique([...$excludedCurrencies, ...$currentExcluded])),
            'range' => $range,
            'changeAmount' => round($changeAmount, 2),
            'changePercent' => $changePercent !== null ? round($changePercent, 1) : null,
        ];
    }
}
