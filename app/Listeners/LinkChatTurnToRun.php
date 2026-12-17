<?php

namespace App\Listeners;

use App\Ai\Middleware\EnsureAssistantAllowance;
use Laravel\Converse\Events\WebTurnAccepted;

/**
 * Notes which run answers the message just counted, so that if the run fails
 * exactly that message is given back (see RefundFailedChatTurn). Converse
 * fires this in the request that sent the message.
 */
class LinkChatTurnToRun
{
    public function handle(WebTurnAccepted $event): void
    {
        request()->attributes->get(EnsureAssistantAllowance::COUNTED_TURN)?->update(['run_id' => $event->runId()]);
    }
}
