<?php

namespace App\Http\Resources\Api;

use App\Models\RecurringTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RecurringTransaction
 */
class RecurringTransactionResource extends JsonResource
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
            'description' => $this->description,
            'frequency' => $this->frequency,
            'nextDueDate' => $this->next_due_date?->toDateString(),
            'isActive' => (bool) $this->is_active,
            // What it costs or earns per month, to total schedules of different frequencies.
            'monthlyEquivalent' => round($this->monthlyEquivalent(), 2),
            'accountId' => $this->account_id,
            'account' => $this->whenLoaded('account', fn () => $this->account ? [
                'id' => $this->account->id,
                'name' => $this->account->name,
                'currency' => $this->account->currency,
            ] : null),
            'categoryId' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category ? CategoryResource::make($this->category) : null),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
