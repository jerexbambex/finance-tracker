<?php

namespace App\Http\Requests\Api\Transactions;

use App\Models\RecurringTransaction;
use App\Models\Reminder;
use App\Models\Transaction;
use App\Rules\RefundCategory;
use App\Support\ReceiptUpload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Creating or replacing an income/expense transaction. Leaving out tags or
 * splits on an edit keeps them; an empty list removes them.
 */
class SaveTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The API's names for the fields SaveTransaction reports errors on. */
    public const ERROR_KEYS = [
        'account_id' => 'accountId',
        'category_id' => 'categoryId',
        'transaction_date' => 'date',
        'refund_of_id' => 'refundOfId',
        'transfer_direction' => 'transferDirection',
        'neutral_kind' => 'neutralKind',
        'reminder_id' => 'reminderId',
        'recurring_transaction_id' => 'recurringTransactionId',
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'accountId' => ['required', 'uuid', Rule::exists('accounts', 'id')->where('user_id', $this->user()->id)],
            'categoryId' => ['nullable', 'uuid', $this->usableCategory(), new RefundCategory($this->input('type'))],
            // A refund is money back on spending: filed under the category it came from, not split.
            // Neutral is money that is neither income nor spending: no category, not split.
            'type' => ['required', Rule::in(['income', 'expense', 'refund', 'neutral'])],
            // Which way neutral money went, and why it's neutral. SaveTransaction checks they're there.
            'transferDirection' => ['nullable', 'prohibited_unless:type,neutral', Rule::in(['in', 'out'])],
            'neutralKind' => ['nullable', 'prohibited_unless:type,neutral', Rule::in(Transaction::NEUTRAL_KINDS)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
            'description' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
            'splits' => ['sometimes', 'array', 'max:50', 'prohibited_if:type,refund,neutral'],
            // The purchase a refund gives money back on; SaveTransaction checks it.
            'refundOfId' => ['sometimes', 'nullable', 'uuid'],
            'splits.*.categoryId' => ['required', 'uuid', $this->usableCategory()],
            'splits.*.amount' => ['required', 'numeric', 'min:0.01'],
            'splits.*.description' => ['nullable', 'string', 'max:255'],
            'receipt' => ReceiptUpload::rules(required: false),
            // The bill this pays, when creating: see RecordBillPayment. An
            // existing transaction is linked with POST /transactions/{id}/bill.
            'reminderId' => [$this->creating() ? 'nullable' : 'prohibited', 'uuid', 'prohibits:recurringTransactionId', Rule::exists('reminders', 'id')->where('user_id', $this->user()->id)],
            'recurringTransactionId' => [$this->creating() ? 'nullable' : 'prohibited', 'uuid', Rule::exists('recurring_transactions', 'id')->where('user_id', $this->user()->id)],
        ];
    }

    /** The bill the new transaction pays, if the request names one. */
    public function bill(): Reminder|RecurringTransaction|null
    {
        return match (true) {
            $this->filled('reminderId') => Reminder::findOrFail($this->validated('reminderId')),
            $this->filled('recurringTransactionId') => RecurringTransaction::findOrFail($this->validated('recurringTransactionId')),
            default => null,
        };
    }

    private function creating(): bool
    {
        return $this->isMethod('POST');
    }

    /**
     * @return array<string, mixed>
     */
    public function transactionData(): array
    {
        return [
            'account_id' => $this->validated('accountId'),
            'category_id' => $this->validated('categoryId'),
            'type' => $this->validated('type'),
            'amount' => $this->validated('amount'),
            'description' => $this->validated('description'),
            'transaction_date' => $this->validated('date'),
            'notes' => $this->validated('notes'),
            'transfer_direction' => $this->validated('transferDirection'),
            'neutral_kind' => $this->validated('neutralKind'),
            // Left out of an edit, a refund keeps its link.
            ...($this->has('refundOfId') ? ['refund_of_id' => $this->validated('refundOfId')] : []),
        ];
    }

    /** @return list<string>|null */
    public function tagNames(): ?array
    {
        return $this->has('tags') ? array_values($this->validated('tags', [])) : null;
    }

    /** @return list<array{category_id: string, amount: mixed, description: ?string}>|null */
    public function splits(): ?array
    {
        if (! $this->has('splits')) {
            return null;
        }

        return collect($this->validated('splits', []))->map(fn (array $split) => [
            'category_id' => $split['categoryId'],
            'amount' => $split['amount'],
            'description' => $split['description'] ?? null,
        ])->values()->all();
    }

    /** The user's own categories, or the shared system ones. */
    private function usableCategory(): Exists
    {
        return Rule::exists('categories', 'id')->where(fn ($query) => $query->where('user_id', $this->user()->id)->orWhereNull('user_id'));
    }
}
