<?php

namespace App\Ai\Middleware;

use App\Models\User;
use App\Services\AiUsage;
use Closure;
use Laravel\Converse\BotEvents\Message;
use Laravel\Converse\Contracts\BotEvent;
use Laravel\Converse\Markdown;

/**
 * Runs before the assistant answers a message. Over the plan's limits (or
 * with an overlong message) it replies with why and drops the message, so
 * the model is never called; otherwise it counts the message.
 *
 * Approving or rejecting a change comes through here too. It finishes a
 * message that was already counted, so it isn't counted again.
 */
class EnsureAssistantAllowance
{
    /** Enough for any question; stops whole statements being pasted in to read. */
    public const MAX_MESSAGE_LENGTH = 2000;

    /** Request attribute holding the message this request counted, for LinkChatTurnToRun. */
    public const COUNTED_TURN = 'assistant.counted_turn';

    public function __construct(private AiUsage $usage) {}

    public function handle(BotEvent $event, Closure $next): mixed
    {
        $user = request()->user() ?? $event->account();

        if (! $user instanceof User) {
            return null;
        }

        if ($event instanceof Message && mb_strlen($event->text()) > self::MAX_MESSAGE_LENGTH) {
            $event->thread()->send(Markdown::make('That message is too long for me. Please keep it under '.number_format(self::MAX_MESSAGE_LENGTH).' characters. To bring in a bank statement, use **Import** on the Transactions page.'));

            return null;
        }

        $turn = $this->answersApproval() ? $this->usage->approvalRefusal($user) : $this->usage->startChatTurn($user);

        if (is_string($turn)) {
            $event->thread()->send(Markdown::make($turn.' [See plans](/settings/billing)'));

            return null;
        }

        if ($turn) {
            request()->attributes->set(self::COUNTED_TURN, $turn);
            // Converse can still turn the message away (another one got into this chat first): then it doesn't count.
            defer(fn () => $turn->run_id ?? $turn->delete())->always();
        }

        return $next($event);
    }

    /**
     * Whether the request answers the chat's open approvals. Converse has
     * already checked that they are open, and ignores any message sent with
     * the answer, so this can't be used to send one for free.
     */
    private function answersApproval(): bool
    {
        return request()->has('resume');
    }
}
