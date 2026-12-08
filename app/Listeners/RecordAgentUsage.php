<?php

namespace App\Listeners;

use App\Ai\Contracts\MetersUsage;
use App\Services\AiUsage;
use Laravel\Ai\Events\StepCompleted;

/**
 * Records every model call an AI SDK agent makes against its user's monthly
 * AI allowance: the assistant (each step of an answer) and spending insights.
 */
class RecordAgentUsage
{
    public function __construct(private AiUsage $usage) {}

    public function handle(StepCompleted $event): void
    {
        if (! $event->agent instanceof MetersUsage || ! ($owner = $event->agent->usageOwner())) {
            return;
        }

        $tokens = $event->response->usage;

        $this->usage->record(
            $owner,
            $event->agent->usageFeature(),
            $event->response->meta->model ?? $event->model,
            $tokens->inputTokens,
            $tokens->outputTokens,
            $tokens->cacheReadInputTokens ?? 0,
            $tokens->cacheWriteInputTokens ?? 0,
        );
    }
}
