<?php

namespace App\Listeners;

use App\Ai\Agents\Assistant;
use App\Services\Statements\AiUsage;
use Laravel\Ai\Events\StepCompleted;

/**
 * Adds each model call the assistant makes to the user's monthly AI usage,
 * which the plan's spending cap counts.
 */
class RecordAssistantUsage
{
    public function __construct(private AiUsage $usage) {}

    public function handle(StepCompleted $event): void
    {
        if (! $event->agent instanceof Assistant || ! $event->agent->user) {
            return;
        }

        $this->usage->recordChatStep(
            $event->agent->user,
            $event->response->meta->model ?? $event->model,
            $event->response->usage->inputTokens,
            $event->response->usage->outputTokens,
        );
    }
}
