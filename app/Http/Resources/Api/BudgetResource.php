<?php

namespace App\Http\Resources\Api;

use App\Models\Budget;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Budget
 */
class BudgetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $amount = (float) $this->amount;
        $spent = (float) $this->getSpentAmount();

        return [
            'id' => $this->id,
            'categoryId' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category ? CategoryResource::make($this->category) : null),
            'amount' => $amount,
            'currency' => $this->currency,
            'periodType' => $this->period_type,
            'periodYear' => $this->period_year,
            'periodMonth' => $this->period_month,
            'autoRollover' => (bool) $this->auto_rollover,
            'spent' => $spent,
            'remaining' => round($amount - $spent, 2),
            'percentage' => $amount > 0 ? round($spent / $amount * 100, 1) : 0,
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
