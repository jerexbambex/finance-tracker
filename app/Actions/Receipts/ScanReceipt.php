<?php

namespace App\Actions\Receipts;

use App\Models\Account;
use App\Models\AiUsageRecord;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AiUsage;
use App\Services\CategorySuggester;
use App\Services\Receipts\ReceiptReader;
use App\Services\Receipts\UnreadableReceipt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Reads a receipt into a transaction draft for the user to check and save.
 * Nothing is saved here: the web form and the app show the draft, and the
 * receipt goes up again with the transaction (or onto one it matches).
 *
 * Checks the plan's receipt scans and AI allowance first; every scan Claude
 * is paid for is recorded, even one that finds no receipt. A re-read by the
 * stronger model is recorded as an extra call: costed, not another scan.
 */
class ScanReceipt
{
    /** Purchases this many days either side of the receipt's date can be the same one. */
    private const MATCH_DAYS = 3;

    /** Longest notes written from the receipt's items. */
    private const NOTES_MAX = 1000;

    public function __construct(private ReceiptReader $reader, private AiUsage $usage, private CategorySuggester $suggester) {}

    /**
     * The draft, in the transaction's own fields (type, description, amount,
     * date, category_id, account_id, notes) plus what was read to fill them.
     *
     * @return array{type: string, description: ?string, amount: ?float, currency: ?string, date: ?string, category_id: ?string, category_source: ?string, account_id: ?string, notes: ?string, items: list<array{name: string, amount: float}>, tax: ?float, payment_method: ?string, legible: bool, matches: list<array{id: string, description: string, amount: float, currency: string, date: string, account_name: ?string, has_receipt: bool}>}
     *
     * @throws UnreadableReceipt
     */
    public function handle(User $user, UploadedFile $file): array
    {
        // One scan at a time per user, so scans sent side by side can't
        // all slip under the plan's limit.
        $lock = Cache::lock("receipt-scan:{$user->id}", 60);
        if (! $lock->get()) {
            throw new UnreadableReceipt('A receipt is already being read. Try again in a moment.', reason: 'busy');
        }

        try {
            return $this->scan($user, $file);
        } finally {
            $lock->release();
        }
    }

    private function scan(User $user, UploadedFile $file): array
    {
        if ($refusal = $this->usage->receiptRefusal($user)) {
            throw new UnreadableReceipt($refusal['message'], reason: $refusal['reason']);
        }

        $categories = $this->categories($user);
        $today = now($user->timezone ?: config('app.timezone'))->toDateString();

        try {
            $read = $this->reader->read($file, $categories->keys()->all(), $today, $user->base_currency ? strtoupper($user->base_currency) : null);
        } catch (UnreadableReceipt $e) {
            if ($e->usage !== null) {
                $this->usage->record($user, AiUsageRecord::RECEIPT, $e->usage['model'], $e->usage['input_tokens'], $e->usage['output_tokens']);
            }

            throw $e;
        }

        // A re-read by the stronger model is a second call: each is costed,
        // but it's still one scan of the plan's.
        foreach (array_values($read['reads'] ?? [$read]) as $i => $call) {
            $this->usage->record($user, AiUsageRecord::RECEIPT, $call['model'], $call['input_tokens'], $call['output_tokens'], extraCall: $i > 0);
        }

        if (! $read['is_receipt']) {
            throw new UnreadableReceipt('This doesn’t look like a receipt. Try a clear photo of the whole receipt.', reason: 'not_receipt');
        }

        $type = $read['is_refund'] ? 'refund' : 'expense';
        // What the user filed this shop under before beats the model's guess:
        // it's their budget, and their habits.
        $history = $read['merchant'] !== null ? $this->suggester->suggest($user, $read['merchant'], $type) : null;
        $category = $history['category_id'] ?? ($read['category'] !== null ? $categories->get($read['category']) : null);

        return [
            'type' => $type,
            'description' => $read['merchant'],
            'amount' => $read['total'],
            'currency' => $read['currency'],
            'date' => $read['date'],
            'category_id' => $category,
            'category_source' => $category === null ? null : ($history !== null ? 'history' : 'receipt'),
            'account_id' => $this->account($user, $read, $history['matched'] ?? null),
            'notes' => $this->notes($read),
            'items' => $read['items'],
            'tax' => $read['tax'],
            'payment_method' => $read['payment_method'],
            // False: the total may be wrong. Ask the user to check it.
            'legible' => $read['legible'] && $read['total'] !== null && ($read['adds_up'] ?? null) !== false,
            'matches' => $type === 'expense' ? $this->matches($user, $read['total'], $read['date'], $read['currency']) : [],
        ];
    }

    /**
     * The account the receipt was most likely paid from, or null to leave the
     * user's choice: the card whose last four digits are in an account's name
     * or description; the only cash account, for cash; the account this shop
     * was paid from last time; or the only account in the receipt's currency.
     */
    private function account(User $user, array $read, ?string $pastDescription): ?string
    {
        $accounts = $user->accounts()->where('is_active', true)
            ->when($read['currency'] !== null, fn ($q) => $q->where('currency', $read['currency']))
            ->get(['id', 'name', 'type', 'description', 'currency']);

        if ($read['card_last4'] !== null) {
            $card = $accounts->filter(fn (Account $a) => str_contains($a->name.' '.$a->description, $read['card_last4']));
            if ($card->count() === 1) {
                return $card->first()->id;
            }
        }

        if ($read['payment_method'] === 'cash') {
            $cash = $accounts->where('type', 'cash');
            if ($cash->count() === 1) {
                return $cash->first()->id;
            }
        }

        if ($pastDescription !== null && $read['payment_method'] !== 'cash') {
            $last = $user->transactions()->where('description', $pastDescription)->latest('transaction_date')->value('account_id');
            if ($last !== null && $accounts->contains('id', $last)) {
                return $last;
            }
        }

        return $read['currency'] !== null && $accounts->count() === 1 ? $accounts->first()->id : null;
    }

    /** What was bought, for the transaction's notes: "Bread 1,200.00; Milk 2,450.50 · VAT 1,287.00 · Card ••4421". */
    private function notes(array $read): ?string
    {
        $parts = [];
        if ($read['items'] !== []) {
            $parts[] = implode('; ', array_map(fn ($item) => $item['name'].' '.number_format($item['amount'], 2), $read['items']));
        }
        if ($read['discount'] !== null) {
            $parts[] = 'Discount '.number_format($read['discount'], 2);
        }
        if ($read['tax'] !== null) {
            $parts[] = 'Tax '.number_format($read['tax'], 2).($read['tax_included'] ? ' (included)' : '');
        }
        if ($read['tip'] !== null) {
            $parts[] = 'Tip '.number_format($read['tip'], 2);
        }
        $paid = match ($read['payment_method']) {
            'cash' => 'Paid in cash',
            'card' => 'Paid by card'.($read['card_last4'] ? ' ••'.$read['card_last4'] : ''),
            'transfer' => 'Paid by transfer',
            'mobile_money' => 'Paid by mobile money',
            default => null,
        };
        if ($paid !== null) {
            $parts[] = $paid;
        }

        $notes = implode(' · ', $parts);
        if (mb_strlen($notes) > self::NOTES_MAX) {
            $notes = rtrim(mb_substr($notes, 0, self::NOTES_MAX - 1)).'…';
        }

        return $notes !== '' ? $notes : null;
    }

    /**
     * The spending categories the user can file under, name => id. Their own
     * category wins over an app default with the same name.
     *
     * @return Collection<string, string>
     */
    private function categories(User $user)
    {
        return Category::where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'))
            ->where('is_active', true)
            ->where('type', 'expense')
            ->orderByRaw('user_id is null')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->unique('name')
            ->mapWithKeys(fn (Category $category) => [$category->name => $category->id]);
    }

    /**
     * The user's purchases this receipt may already be recorded as (from a
     * statement import, say): same amount, within a few days, newest first.
     *
     * @return list<array{id: string, description: string, amount: float, currency: string, date: string, account_name: ?string, has_receipt: bool}>
     */
    private function matches(User $user, ?float $total, ?string $date, ?string $currency): array
    {
        if ($total === null || $date === null) {
            return [];
        }

        $day = Carbon::parse($date);

        return $user->transactions()
            ->where('type', 'expense')
            ->where('amount', (int) round($total * 100))
            ->whereBetween('transaction_date', [$day->copy()->subDays(self::MATCH_DAYS)->toDateString(), $day->copy()->addDays(self::MATCH_DAYS)->toDateString()])
            ->when($currency !== null, fn ($q) => $q->where('currency', $currency))
            ->with(['account:id,name', 'media'])
            ->orderByDesc('transaction_date')
            ->limit(3)
            ->get()
            ->map(fn (Transaction $t) => [
                'id' => $t->id,
                'description' => $t->description,
                'amount' => (float) $t->amount,
                'currency' => $t->currency,
                'date' => $t->transaction_date->toDateString(),
                'account_name' => $t->account?->name,
                'has_receipt' => $t->getFirstMedia('receipts') !== null,
            ])
            ->values()
            ->all();
    }
}
