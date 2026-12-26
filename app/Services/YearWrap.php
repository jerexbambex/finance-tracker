<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use App\Services\Income\MoneyInSender;
use App\Support\Percentages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A user's year in money, for the app's Wrap ("Your 2026 in money"): what
 * came in, what was spent and on what, and the habits behind it.
 *
 * One currency at a time, since adding currencies up needs a rate for every
 * day of the year. Only confirmed income counts, never transfers or money
 * held for someone. While the year runs, everything is up to today in the
 * user's timezone, and says so (is_complete).
 */
class YearWrap
{
    private const TOP_CATEGORIES = 5;

    /** Somewhere is a favourite once the user has been there this often. */
    private const FAVOURITE_FROM = 3;

    /** Refunded purchases can hide the biggest one that was kept, so look past a few. */
    private const BIGGEST_CANDIDATES = 50;

    /** Bank fees come up more than any shop, but nobody chose to go there. */
    private const FEES = '/(?<![a-z])(charges?|fees?|vat|levy|commission|stamp duty|sms alerts?|maintenance|emtl)(?![a-z])/i';

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, int $year, ?string $currency = null): array
    {
        $currency ??= $user->base_currency ?: 'USD';
        $today = $user->localToday();
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $lastDay = Carbon::create($year, 12, 31)->startOfDay();
        $isComplete = $today->gt($lastDay);
        $end = $isComplete ? $lastDay : $today->copy();

        $days = $this->days($user, $currency, $start, $end);
        $months = $this->months($days, $year);
        $income = $days->sum('income');
        $spent = max(0, $days->sum('spent'));

        // Before the first transaction nobody was counting: those days aren't quiet ones.
        $firstEver = $this->rows($user, $currency)->min('transactions.transaction_date');
        $countedFrom = $firstEver === null ? null : Carbon::parse($firstEver)->startOfDay()->max($start);

        return [
            'year' => $year,
            'currency' => $currency,
            'is_complete' => $isComplete,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'transaction_count' => (int) $days->sum('count'),
            'income' => $income / 100,
            'spent' => $spent / 100,
            'kept' => ($income - $spent) / 100,
            'kept_percentage' => $income > 0 ? round(($income - $spent) / $income * 100, 1) : null,
            'months' => $months->map(fn (array $m) => ['month' => $m['month'], 'income' => $m['income'] / 100, 'spent' => $m['spent'] / 100])->all(),
            ...$this->monthExtremes($months, $countedFrom, $end),
            'top_categories' => $this->topCategories($user, $currency, $start, $end),
            'biggest_purchase' => $this->biggestPurchase($user, $currency, $start, $end),
            'favourite_place' => $this->favouritePlace($user, $currency, $start, $end),
            'busiest_weekday' => $this->busiestWeekday($days),
            'no_spend_days' => $countedFrom === null || $countedFrom->gt($end) ? 0
                : (int) $countedFrom->diffInDays($end) + 1 - $days->filter(fn ($d) => $d['expenses'] > 0)->count(),
            'goals' => $this->goals($user, $currency, $start, $end),
            'previous_year' => $this->previousYear($user, $currency, $start, $end, $firstEver, $spent),
            'unconfirmed' => $this->unconfirmed($user, $currency, $start, $end),
            'other_currencies' => $this->otherCurrencies($user, $currency, $start, $end),
        ];
    }

    /** The user's transactions in accounts of $currency, over the days from $start to $end. */
    private function rows(User $user, ?string $currency, ?Carbon $start = null, ?Carbon $end = null): Builder
    {
        return Transaction::query()
            ->where('transactions.user_id', $user->id)
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->when($currency !== null, fn ($q) => $q->where('accounts.currency', $currency))
            ->whereIn('transactions.type', ['income', ...Transaction::SPENDING_TYPES])
            ->when($start, fn ($q) => $q->where('transactions.transaction_date', '>=', $start->toDateString()))
            // Before the next day: SQLite keeps a time with the date.
            ->when($end, fn ($q) => $q->where('transactions.transaction_date', '<', $end->copy()->addDay()->toDateString()));
    }

    /**
     * Each day with transactions, amounts in cents.
     *
     * @return Collection<string, array{income: int, spent: int, expenses: int, count: int}>
     */
    private function days(User $user, string $currency, Carbon $start, Carbon $end): Collection
    {
        return $this->rows($user, $currency, $start, $end)
            ->selectRaw("SUBSTR(transactions.transaction_date, 1, 10) as day,
                SUM(CASE WHEN transactions.type = 'income' THEN transactions.amount ELSE 0 END) as income,
                SUM(CASE WHEN transactions.type = 'income' THEN 0 ELSE ".Transaction::sqlSpent()." END) as spent,
                SUM(CASE WHEN transactions.type = 'expense' THEN 1 ELSE 0 END) as expenses,
                COUNT(*) as n")
            ->groupBy('day')
            ->orderBy('day')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($row) => [$row->day => [
                'income' => (int) $row->income,
                'spent' => (int) $row->spent,
                'expenses' => (int) $row->expenses,
                'count' => (int) $row->n,
            ]]);
    }

    /**
     * All twelve months, amounts in cents. Refunds can outweigh a month's
     * spending: that's nothing spent, not less.
     *
     * @return Collection<int, array{month: string, income: int, spent: int}>
     */
    private function months(Collection $days, int $year): Collection
    {
        $byMonth = $days->groupBy(fn ($day, string $date) => substr($date, 0, 7), preserveKeys: true);

        return collect(range(1, 12))->map(function (int $month) use ($byMonth, $year) {
            $key = sprintf('%04d-%02d', $year, $month);
            $rows = $byMonth->get($key, collect());

            return ['month' => $key, 'income' => $rows->sum('income'), 'spent' => max(0, $rows->sum('spent'))];
        });
    }

    /**
     * The months the most and the least was spent in. Only whole months can
     * be the quietest: one that is half counted always looks quiet.
     *
     * @return array{biggest_month: ?array{month: string, spent: float}, quietest_month: ?array{month: string, spent: float}}
     */
    private function monthExtremes(Collection $months, ?Carbon $countedFrom, Carbon $end): array
    {
        $shape = fn (?array $m) => $m === null ? null : ['month' => $m['month'], 'spent' => $m['spent'] / 100];
        $spending = $months->filter(fn (array $m) => $m['spent'] > 0);
        $biggest = $spending->sortByDesc('spent')->first();
        $quietest = $spending
            ->filter(function (array $m) use ($countedFrom, $end) {
                $first = Carbon::parse($m['month'].'-01');

                return $countedFrom !== null && $first->gte($countedFrom->copy()->startOfDay()) && $first->copy()->endOfMonth()->startOfDay()->lte($end);
            })
            ->sortBy('spent')
            ->first();

        return [
            'biggest_month' => $shape($biggest),
            'quietest_month' => $quietest === null || $quietest['month'] === $biggest['month'] ? null : $shape($quietest),
        ];
    }

    /** @return list<array{name: string, amount: float, count: int, percentage: float}> */
    private function topCategories(User $user, string $currency, Carbon $start, Carbon $end): array
    {
        $rows = Transaction::spendByCategory($user->id, $start->toDateString(), $end->toDateString().' 23:59:59')
            ->where('currency', $currency)
            ->sortByDesc('amount')
            ->values();
        $percentages = Percentages::of($rows->pluck('amount')->all());

        return $rows->take(self::TOP_CATEGORIES)->map(fn ($row, int $i) => [
            'name' => $row->name,
            'amount' => round($row->amount, 2),
            'count' => $row->count,
            'percentage' => $percentages[$i],
        ])->all();
    }

    /** The largest expense, less what was refunded on it. */
    private function biggestPurchase(User $user, string $currency, Carbon $start, Carbon $end): ?array
    {
        $biggest = $this->rows($user, $currency, $start, $end)
            ->where('transactions.type', 'expense')
            ->select('transactions.*')
            ->with('category')
            ->withSum('refunds as refunded_cents', 'amount')
            ->orderByDesc('transactions.amount')
            ->orderBy('transactions.transaction_date')
            ->limit(self::BIGGEST_CANDIDATES)
            ->get()
            ->map(fn (Transaction $t) => ['transaction' => $t, 'net' => (int) $t->getRawOriginal('amount') - (int) $t->refunded_cents])
            ->filter(fn (array $row) => $row['net'] > 0)
            ->sortByDesc('net')
            ->first();

        return $biggest === null ? null : [
            'description' => $biggest['transaction']->description,
            'amount' => $biggest['net'] / 100,
            'date' => $biggest['transaction']->transaction_date->toDateString(),
            'category' => $biggest['transaction']->category?->name,
        ];
    }

    /**
     * Where the user spent most often. Bills and bank fees come round on
     * their own, so they don't count. Null until somewhere stands out.
     */
    private function favouritePlace(User $user, string $currency, Carbon $start, Carbon $end): ?array
    {
        $places = [];
        $this->rows($user, $currency, $start, $end)
            ->where('transactions.type', 'expense')
            ->whereNull('transactions.reminder_id')
            ->whereNull('transactions.recurring_transaction_id')
            ->where('transactions.is_recurring', false)
            ->whereNotNull('transactions.description')
            ->groupBy('transactions.description')
            ->selectRaw('transactions.description, COUNT(*) as n, SUM(transactions.amount) as total')
            ->orderByDesc('n')
            ->toBase()
            ->get()
            ->each(function ($row) use (&$places) {
                // The same shop has another reference on every bank row.
                $key = preg_match(self::FEES, $row->description) ? null : MoneyInSender::key($row->description);
                if ($key === null) {
                    return;
                }
                // Most frequent first, so its spelling names the place.
                $places[$key] ??= ['name' => $row->description, 'count' => 0, 'total' => 0];
                $places[$key]['count'] += (int) $row->n;
                $places[$key]['total'] += (int) $row->total;
            });

        $top = collect($places)->sortBy([['count', 'desc'], ['total', 'desc']])->first();

        return $top === null || $top['count'] < self::FAVOURITE_FROM ? null
            : ['name' => $top['name'], 'count' => $top['count'], 'total' => $top['total'] / 100];
    }

    /** The day of the week most is spent on: 1 is Monday, 7 Sunday. */
    private function busiestWeekday(Collection $days): ?array
    {
        $top = $days
            ->groupBy(fn (array $day, string $date) => Carbon::parse($date)->dayOfWeekIso, preserveKeys: true)
            ->map(fn (Collection $rows, int $weekday) => ['weekday' => $weekday, 'spent' => $rows->sum('spent') / 100, 'count' => $rows->sum('expenses')])
            ->sortByDesc('spent')
            ->first();

        return $top === null || $top['spent'] <= 0 ? null : $top;
    }

    /** What went into goals over the year (less withdrawals), and the ones it finished. */
    private function goals(User $user, string $currency, Carbon $start, Carbon $end): array
    {
        $goals = $user->goals()
            ->where('currency', $currency)
            ->withSum(['contributions as year_cents' => fn ($q) => $q
                ->where('contribution_date', '>=', $start->toDateString())
                ->where('contribution_date', '<', $end->copy()->addDay()->toDateString())], 'amount')
            ->get()
            ->filter(fn ($goal) => (int) $goal->year_cents !== 0);

        return [
            'saved' => max(0, $goals->sum(fn ($goal) => (int) $goal->year_cents)) / 100,
            'reached' => $goals->filter(fn ($goal) => $goal->is_completed && $goal->year_cents > 0)->pluck('name')->values()->all(),
        ];
    }

    /**
     * The same days a year earlier. Null unless the user was already
     * recording by the end of that January: half a year isn't a comparison.
     */
    private function previousYear(User $user, string $currency, Carbon $start, Carbon $end, ?string $firstEver, int $spent): ?array
    {
        $previousStart = $start->copy()->subYear();
        if ($firstEver === null || Carbon::parse($firstEver)->gt($previousStart->copy()->endOfMonth())) {
            return null;
        }

        $before = max(0, $this->days($user, $currency, $previousStart, $end->copy()->subYearNoOverflow())->sum('spent'));

        return $before === 0 ? null : [
            'spent' => $before / 100,
            'change_percentage' => round(($spent - $before) / $before * 100, 1),
        ];
    }

    /** Money in the user hasn't said is income: it could change these figures. */
    private function unconfirmed(User $user, string $currency, Carbon $start, Carbon $end): array
    {
        $row = $user->transactions()
            ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
            ->where('accounts.currency', $currency)
            ->where('transactions.type', 'neutral')
            ->where('transactions.neutral_kind', Transaction::UNCONFIRMED)
            ->where('transactions.transaction_date', '>=', $start->toDateString())
            ->where('transactions.transaction_date', '<', $end->copy()->addDay()->toDateString())
            ->selectRaw('COUNT(*) as n, SUM(transactions.amount) as total')
            ->toBase()
            ->first();

        return ['count' => (int) $row->n, 'total' => (int) $row->total / 100];
    }

    /** @return list<string> Currencies the year also has transactions in. */
    private function otherCurrencies(User $user, string $currency, Carbon $start, Carbon $end): array
    {
        return $this->rows($user, null, $start, $end)
            ->where('accounts.currency', '<>', $currency)
            ->distinct()
            ->orderBy('accounts.currency')
            ->pluck('accounts.currency')
            ->all();
    }
}
