<?php

namespace App\Http\Requests\Api\Transactions;

use App\Models\Transaction;
use App\Services\TransactionList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'accountId' => ['nullable', 'uuid'],
            'categoryId' => ['nullable', 'uuid'],
            'type' => ['nullable', Rule::in(['income', 'expense', 'refund', 'transfer', 'opening', 'adjustment', 'neutral'])],
            'neutralKind' => ['nullable', Rule::in([...Transaction::NEUTRAL_KINDS, Transaction::UNCONFIRMED])],
            'currency' => ['nullable', 'string', 'size:3'],
            'dateFrom' => ['nullable', 'date'],
            // A preset start date, worked out in the user's timezone. Not with dateFrom.
            'range' => ['nullable', Rule::in(TransactionList::RANGES), 'prohibits:dateFrom'],
            'dateTo' => ['nullable', 'date', 'after_or_equal:dateFrom'],
            'search' => ['nullable', 'string', 'max:255'],
            'amountMin' => ['nullable', 'numeric', 'min:0'],
            'amountMax' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', Rule::in(['date_desc', 'date_asc', 'amount_desc', 'amount_asc'])],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
            // Paging is by number or, when `cursor` is sent, by cursor: not both.
            'page' => ['nullable', 'integer', 'min:1', Rule::prohibitedIf(fn () => $this->has('cursor'))],
            // Send it (empty for the first page) to page by cursor instead of page number.
            'cursor' => ['nullable', 'string', 'max:1024'],
        ];
    }
}
