<?php

namespace App\Http\Resources\Api;

use App\Models\Reminder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reminder
 */
class ReminderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $today = $request->user()?->localToday();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'amount' => $this->amount !== null ? (float) $this->amount : null,
            'dueDate' => $this->due_date?->toDateString(),
            'isRecurring' => (bool) $this->is_recurring,
            'frequency' => $this->frequency,
            'isCompleted' => (bool) $this->is_completed,
            'completedAt' => $this->completed_at?->toIso8601String(),
            'status' => match (true) {
                (bool) $this->is_completed => 'completed',
                $this->isOverdue($today) => 'overdue',
                $this->isDueToday($today) => 'today',
                $this->isDueSoon($today) => 'soon',
                default => 'upcoming',
            },
            // The transaction recorded as its payment, if any.
            'paymentId' => $this->whenLoaded('payment', fn () => $this->payment?->id),
            'categoryId' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category ? CategoryResource::make($this->category) : null),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
