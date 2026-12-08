<?php

namespace App\Ai\Tools;

use App\Models\Account;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class ListAccounts extends FinanceTool
{
    public function description(): string
    {
        return 'List the user’s accounts with their id, type, currency and current balance. Call this to find an account id by name before listing or adding transactions.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'include_inactive' => $schema->boolean()->description('Also list closed (inactive) accounts.'),
        ];
    }

    public function handle(Request $request): string
    {
        $accounts = Account::where('user_id', $this->user->id)
            ->when(! ($request['include_inactive'] ?? false), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get()
            ->map(fn (Account $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'type' => $a->type,
                'currency' => $a->currency,
                'balance' => (float) $a->balance,
                'active' => (bool) $a->is_active,
            ]);

        return $this->json(['accounts' => $accounts, 'base_currency' => $this->user->base_currency]);
    }
}
