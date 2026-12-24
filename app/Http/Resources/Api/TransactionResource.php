<?php

namespace App\Http\Resources\Api;

use App\Models\Transaction;
use App\Models\TransactionSplit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transaction
 */
class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'description' => $this->description,
            'notes' => $this->notes,
            'date' => $this->transaction_date?->toDateString(),
            'accountId' => $this->account_id,
            'account' => $this->whenLoaded('account', fn () => [
                'id' => $this->account->id,
                'name' => $this->account->name,
                'currency' => $this->account->currency,
            ]),
            'categoryId' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category ? CategoryResource::make($this->category) : null),
            'transferGroupId' => $this->transfer_group_id,
            'transferDirection' => $this->transfer_direction,
            'neutralKind' => $this->neutral_kind,
            'isRecurring' => (bool) $this->is_recurring,
            // A refund's purchase, and on a purchase how much has come back.
            'refundOfId' => $this->refund_of_id,
            'refundOf' => $this->whenLoaded('refundOf', fn () => $this->refundOf === null ? null : [
                'id' => $this->refundOf->id,
                'description' => $this->refundOf->description,
                'amount' => (float) $this->refundOf->amount,
                'date' => $this->refundOf->transaction_date?->toDateString(),
            ]),
            // The bill this pays: a reminder, or one due date of a recurring schedule.
            'reminderId' => $this->reminder_id,
            'recurringTransactionId' => $this->recurring_transaction_id,
            'billDueDate' => $this->bill_due_date?->toDateString(),
            'refundedAmount' => $this->when(
                $this->type === 'expense' && array_key_exists('refunded_cents', $this->getAttributes()),
                fn () => (int) $this->refunded_cents / 100,
            ),
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map(fn (Transaction $refund) => [
                'id' => $refund->id,
                'description' => $refund->description,
                'amount' => (float) $refund->amount,
                'date' => $refund->transaction_date?->toDateString(),
            ])->values()),
            'splits' => $this->whenLoaded('splits', fn () => $this->splits->map(fn (TransactionSplit $split) => [
                'id' => $split->id,
                'categoryId' => $split->category_id,
                'category' => $split->relationLoaded('category') && $split->category ? CategoryResource::make($split->category) : null,
                'amount' => (float) $split->amount,
                'description' => $split->description,
            ])->values()),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->pluck('name')->values()),
            'receipt' => $this->whenLoaded('media', function () {
                $media = $this->getFirstMedia('receipts');

                return $media === null ? null : [
                    'url' => $media->getFullUrl(),
                    'name' => $media->file_name,
                    'mimeType' => $media->mime_type,
                    'size' => $media->size,
                ];
            }),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
