<?php

namespace App\Ai\Tools;

use App\Models\Transaction;
use App\Services\BudgetAlerts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Tools\Request;
use Throwable;

/**
 * Records an income or expense. The user approves each one in the chat,
 * seeing exactly what will be saved, before anything is written.
 */
class AddTransaction extends FinanceTool implements Approvable
{
    use InteractsWithApprovals;

    public function description(): string
    {
        return 'Record an income, an expense, or a refund (money back on spending, filed under that spending category; never income) in one of the user’s accounts. The user is shown the details and must approve before it is saved. Get the account id from ListAccounts and, if a category fits, its id from ListCategories.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'account_id' => $schema->string()->required(),
            'type' => $schema->string()->enum(['income', 'expense', 'refund'])->required(),
            'amount' => $schema->number()->min(0.01)->description('Positive amount in the account’s currency.')->required(),
            'description' => $schema->string()->description('Short description, e.g. the merchant.')->required(),
            'date' => $schema->string()->format('date')->description('YYYY-MM-DD; today if not given.'),
            'category_id' => $schema->string(),
        ];
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        $account = $this->ownedAccount($request['account_id'] ?? null);
        $category = $this->usableCategory($request['category_id'] ?? null);
        $amount = number_format((float) ($request['amount'] ?? 0), 2);

        return Approval::required(sprintf(
            'Add %s of %s %s, “%s”, to %s on %s%s.',
            match ($request['type'] ?? '') {
                'income' => 'income',
                'refund' => 'a refund',
                default => 'an expense',
            },
            $account?->currency ?? '',
            $amount,
            $request['description'] ?? '',
            $account?->name ?? 'an unknown account',
            $request['date'] ?? $this->today(),
            $category ? ", filed under {$category->name}" : '',
        ));
    }

    public function handle(Request $request): string
    {
        $data = $request->validate([
            'account_id' => 'required|string',
            'type' => 'required|in:income,expense,refund',
            'amount' => 'required|numeric|min:0.01|max:999999999',
            'description' => 'required|string|max:255',
            'date' => 'nullable|date',
            'category_id' => 'nullable|string',
        ]);

        $account = $this->ownedAccount($data['account_id']);
        if (! $account) {
            return 'Not saved: that account was not found. Call ListAccounts for the right id.';
        }
        $category = null;
        if (! empty($data['category_id'])) {
            $category = $this->usableCategory($data['category_id']);
            // A refund goes back to a spending category.
            if (! $category || $category->type !== Transaction::categoryTypeFor($data['type'])) {
                return 'Not saved: that category was not found for this kind of transaction. Call ListCategories.';
            }
        }

        // Same path as the transaction form: the observer updates the balance in this DB transaction.
        $transaction = DB::transaction(fn () => $this->user->transactions()->create([
            'account_id' => $account->id,
            'category_id' => $category?->id,
            'type' => $data['type'],
            'amount' => $data['amount'],
            'currency' => $account->currency,
            'description' => $data['description'],
            'transaction_date' => $data['date'] ?? $this->today(),
        ]));

        // The transaction is saved by now: an alert that fails to send (mail
        // down, say) must not make the assistant report the save as failed.
        if ($transaction->type === 'expense') {
            try {
                app(BudgetAlerts::class)->checkCategory($this->user, $transaction->category_id, $transaction->transaction_date);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->json(['saved' => true, 'id' => $transaction->id, 'account_balance' => (float) $account->fresh()->balance, 'currency' => $account->currency]);
    }
}
