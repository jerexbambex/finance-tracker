<?php

namespace App\Http\Resources\Api;

use App\Models\Goal;
use App\Models\GoalContribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Goal
 */
class GoalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'targetAmount' => (float) $this->target_amount,
            'currentAmount' => (float) $this->current_amount,
            'currency' => $this->currency,
            'targetDate' => $this->target_date?->toDateString(),
            'category' => $this->category,
            'isCompleted' => (bool) $this->is_completed,
            'percentage' => round((float) $this->getPercentageComplete(), 1),
            'suggestedMonthly' => $this->suggestedMonthlyContribution(),
            'contributions' => $this->whenLoaded('contributions', fn () => $this->contributions->map(fn (GoalContribution $contribution) => [
                'id' => $contribution->id,
                'type' => $contribution->amount < 0 ? 'withdrawal' : 'deposit',
                'amount' => (float) $contribution->amount,
                'date' => $contribution->contribution_date?->toDateString(),
                'note' => $contribution->note,
            ])->values()),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
