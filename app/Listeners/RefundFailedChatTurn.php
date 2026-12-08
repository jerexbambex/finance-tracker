<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\AiUsage;
use Laravel\Converse\Enums\RunStatus;
use Laravel\Converse\Events\WebTurnFinished;

/**
 * An assistant message that failed (an API outage, a crashed worker) gives
 * the user their message back. Whatever model calls it made still count
 * toward the AI allowance: those were paid for.
 */
class RefundFailedChatTurn
{
    public function __construct(private AiUsage $usage) {}

    public function handle(WebTurnFinished $event): void
    {
        if ($event->status() === RunStatus::Failed && ($user = $event->owner()) instanceof User) {
            $this->usage->refundChatTurn($user);
        }
    }
}
