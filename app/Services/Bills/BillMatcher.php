<?php

namespace App\Services\Bills;

use App\Models\RecurringTransaction;
use App\Models\Reminder;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pairs bills with the payments they may be, so the same payment isn't
 * recorded twice (by hand and by a schedule, say). It only suggests: the
 * user says which it is, and nothing is linked or skipped here.
 *
 * A pair matches when the names share a word, with amounts within a quarter
 * of each other (a bill can go up), or when the amount is the same to the
 * kobo within a few days of the due date (bank narrations rarely name the
 * bill: "POS/WEB PMT MULTICHOICE" for "DSTV").
 */
class BillMatcher
{
    /** Same amount this close to the due date matches without the name. */
    private const NEAR_DAYS = 3;

    /** A bill paid up to a month late is still the bill's payment. */
    private const LATE_DAYS = 30;

    /** Days a reminder can be paid before it's due. */
    private const EARLY_DAYS = 7;

    private const LIMIT = 3;

    /** Words in bank narrations and bill names that say nothing about which bill it is. */
    private const NOISE = [
        'the', 'and', 'for', 'from', 'payment', 'pmt', 'pay', 'paid', 'bill', 'bills', 'sub', 'subscription', 'renewal',
        'monthly', 'yearly', 'annual', 'weekly', 'auto', 'pos', 'web', 'online', 'transfer', 'trf', 'nip', 'debit',
        'credit', 'purchase', 'fee', 'fees', 'charge', 'charges', 'ltd', 'limited', 'plc', 'com', 'www', 'nigeria', 'nig',
    ];

    /**
     * Bills a new income or expense may pay ("Is this your DSTV bill?"),
     * and bills already recorded around then that it may be a second copy
     * of (recordedAs). Closest to the date first.
     *
     * @return list<array{kind: 'reminder'|'recurring', id: string, title: string, amount: ?float, due_date: string, recorded_as: ?array{id: string, description: string, amount: float, currency: string, date: string}}>
     */
    public function forTransaction(User $user, string $type, float $amount, CarbonInterface $date, string $description, ?string $exceptId = null): array
    {
        $date = Carbon::parse($date)->startOfDay();
        $found = collect();

        if ($type === 'expense') {
            $user->reminders()
                ->where('is_completed', false)
                ->whereDoesntHave('payment')
                ->whereBetween('due_date', [$date->copy()->subDays(self::LATE_DAYS)->toDateString(), $date->copy()->addDays(self::EARLY_DAYS)->toDateString()])
                ->get()
                ->filter(fn (Reminder $r) => $this->pairs($r->title, $r->amount, $r->due_date, $description, $amount, $date))
                ->each(fn (Reminder $r) => $found->push($this->bill('reminder', $r->id, $r->title, $r->amount, $r->due_date)));
        }

        RecurringTransaction::where('user_id', $user->id)
            ->where('type', $type)
            ->where('is_active', true)
            ->whereBetween('next_due_date', [$date->copy()->subDays(self::LATE_DAYS)->toDateString(), $date->copy()->addDays(self::EARLY_DAYS)->toDateString()])
            ->get()
            // Only a due date the payment can be recorded against (see RecordBillPayment).
            ->filter(fn (RecurringTransaction $s) => $date->gte($s->next_due_date->copy()->subDays($s->earlyDays())))
            ->filter(fn (RecurringTransaction $s) => $this->pairs($s->description, (float) $s->amount, $s->next_due_date, $description, $amount, $date))
            ->each(fn (RecurringTransaction $s) => $found->push($this->bill('recurring', $s->id, $s->description, (float) $s->amount, $s->next_due_date)));

        // Already recorded as a bill's payment a few days either side.
        $user->transactions()
            ->where('type', $type)
            ->where(fn ($q) => $q->whereNotNull('reminder_id')->orWhereNotNull('recurring_transaction_id'))
            ->whereBetween('transaction_date', [$date->copy()->subDays(self::NEAR_DAYS)->toDateString(), $date->copy()->addDays(self::NEAR_DAYS)->toDateString().' 23:59:59'])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->with(['reminder', 'recurringTransaction'])
            ->get()
            ->each(function (Transaction $paid) use ($found, $description, $amount) {
                $bill = $paid->reminder ?? $paid->recurringTransaction;
                if ($bill === null) {
                    return;
                }
                $title = $bill instanceof Reminder ? $bill->title : $bill->description;
                $sameAmount = $this->cents($paid->amount) === $this->cents($amount);
                if (! $sameAmount && ! ($this->sameName($title, $description) && $this->close((float) $paid->amount, $amount))) {
                    return;
                }
                $found->push($this->bill($bill instanceof Reminder ? 'reminder' : 'recurring', $bill->id, $title,
                    $bill->amount === null ? null : (float) $bill->amount, $paid->bill_due_date ?? $paid->transaction_date, [
                        'id' => $paid->id,
                        'description' => $paid->description,
                        'amount' => (float) $paid->amount,
                        'currency' => $paid->currency,
                        'date' => $paid->transaction_date->toDateString(),
                    ]));
            });

        return $found
            ->sortBy(fn (array $bill) => abs(Carbon::parse($bill['recorded_as']['date'] ?? $bill['due_date'])->diffInDays($date)))
            ->unique(fn (array $bill) => $bill['kind'].$bill['id'].$bill['due_date'])
            ->take(self::LIMIT)
            ->values()
            ->all();
    }

    /**
     * Expenses that may already be this reminder's payment (from a statement
     * import, say), so marking it paid can use one instead of adding another.
     * Closest to the due date first.
     *
     * @return Collection<int, Transaction>
     */
    public function forReminder(Reminder $reminder): Collection
    {
        $due = $reminder->due_date->copy()->startOfDay();

        return $reminder->user->transactions()
            ->where('type', 'expense')
            ->whereNull('reminder_id')
            ->whereNull('recurring_transaction_id')
            ->where('is_recurring', false)
            ->whereBetween('transaction_date', [$due->copy()->subDays(self::EARLY_DAYS)->toDateString(), $due->copy()->addDays(self::LATE_DAYS)->toDateString().' 23:59:59'])
            ->with('account:id,name')
            ->get()
            ->filter(fn (Transaction $t) => $this->pairs($reminder->title, $reminder->amount, $due, $t->description, (float) $t->amount, $t->transaction_date))
            ->sortBy(fn (Transaction $t) => abs($t->transaction_date->diffInDays($due)))
            ->take(self::LIMIT)
            ->values();
    }

    /** Whether a payment of $amount on $date called $description may be this bill's. */
    private function pairs(string $title, ?float $billAmount, CarbonInterface $due, string $description, float $amount, CarbonInterface $date): bool
    {
        $near = abs(Carbon::parse($due)->startOfDay()->diffInDays(Carbon::parse($date)->startOfDay())) <= self::NEAR_DAYS;

        return ($this->sameName($title, $description) && ($billAmount === null || $this->close($billAmount, $amount)))
            || ($billAmount !== null && $near && $this->cents($billAmount) === $this->cents($amount));
    }

    private function close(float $billAmount, float $amount): bool
    {
        return abs($billAmount - $amount) <= 0.25 * $billAmount;
    }

    /**
     * The names share a word that means something ("NETFLIX.COM" and
     * "Netflix"): the same word, or one starting with the other when the
     * shorter has 4 letters or more ("netflixcom" and "netflix").
     */
    public function sameName(string $a, string $b): bool
    {
        foreach ($this->words($a) as $x) {
            foreach ($this->words($b) as $y) {
                [$short, $long] = strlen($x) <= strlen($y) ? [$x, $y] : [$y, $x];
                if ($short === $long || (strlen($short) >= 4 && str_starts_with($long, $short))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($words, fn (string $w) => strlen($w) >= 3 && ! ctype_digit($w) && ! in_array($w, self::NOISE, true)));
    }

    private function cents(float|int|string|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /** @param  array<string, mixed>|null  $recordedAs */
    private function bill(string $kind, string $id, string $title, ?float $amount, CarbonInterface $due, ?array $recordedAs = null): array
    {
        return [
            'kind' => $kind,
            'id' => $id,
            'title' => $title,
            'amount' => $amount,
            'due_date' => Carbon::parse($due)->toDateString(),
            'recorded_as' => $recordedAs,
        ];
    }
}
