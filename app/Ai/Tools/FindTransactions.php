<?php

namespace App\Ai\Tools;

use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class FindTransactions extends FinanceTool
{
    private const MAX_RESULTS = 50;

    public function description(): string
    {
        return 'Find the user’s transactions, newest first, filtered by date range, type, account, category or words in the description. Returns at most 50, plus how many matched in total and their sums per currency.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->description('First date, YYYY-MM-DD.'),
            'to' => $schema->string()->format('date')->description('Last date, YYYY-MM-DD.'),
            'type' => $schema->string()->enum(['income', 'expense', 'refund', 'neutral'])->description('A refund is money back on spending; neutral money is neither income nor spending (a loan, money held for someone, a credit not confirmed as income).'),
            'account_id' => $schema->string(),
            'category_id' => $schema->string(),
            'search' => $schema->string()->description('Words to look for in the description.'),
            'limit' => $schema->integer()->min(1)->max(self::MAX_RESULTS),
        ];
    }

    public function handle(Request $request): string
    {
        $data = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date', 'type' => 'nullable|in:income,expense,refund,neutral',
            'account_id' => 'nullable|string', 'category_id' => 'nullable|string', 'search' => 'nullable|string|max:100',
            'limit' => 'nullable|integer|min:1|max:'.self::MAX_RESULTS,
        ]);

        $query = Transaction::where('user_id', $this->user->id)
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('transaction_date', '>=', CarbonImmutable::parse($d)->toDateString()))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('transaction_date', '<', CarbonImmutable::parse($d)->addDay()->toDateString()))
            ->when($data['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($data['account_id'] ?? null, fn ($q, $id) => $q->where('account_id', $id))
            ->when($data['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($data['search'] ?? null, fn ($q, $s) => $q->searchDescription($s, $this->user->id));

        // Split by direction too: amounts are unsigned, and transfers, opening
        // balances and adjustments go either way.
        $totals = (clone $query)->selectRaw('currency, type, transfer_direction, count(*) as n, sum(amount) as total')
            ->groupBy('currency', 'type', 'transfer_direction')->get()
            ->map(fn ($r) => array_filter([
                'currency' => $r->currency,
                'type' => $r->type,
                'direction' => $r->transfer_direction,
                'count' => (int) $r->n,
                'total' => $r->total / 100,
            ], fn ($v) => $v !== null));

        $transactions = $query->with(['account:id,name', 'category:id,name'])
            ->orderByDesc('transaction_date')->orderByDesc('created_at')
            ->limit($data['limit'] ?? 20)
            ->get()
            // Only what an answer needs: every key is paid for on each later call in the turn.
            ->map(fn (Transaction $t) => array_filter([
                // On purchases only, for linking a refund to one (AddTransaction refund_of_id).
                'id' => $t->type === 'expense' ? $t->id : null,
                'date' => $t->transaction_date->toDateString(),
                'description' => $t->description,
                'type' => $t->type,
                // Amounts are unsigned: 'out' is money leaving (a transfer out, a downward adjustment).
                'direction' => $t->transfer_direction,
                'neutral_kind' => $t->neutral_kind,
                'amount' => (float) $t->amount,
                'currency' => $t->currency,
                'account' => $t->account?->name,
                'category' => $t->category?->name,
                'transfer' => $t->transfer_group_id !== null ?: null,
                'refund_of' => $t->refund_of_id,
            ], fn ($v) => $v !== null));

        return $this->json(['transactions' => $transactions, 'totals' => $totals]);
    }
}
