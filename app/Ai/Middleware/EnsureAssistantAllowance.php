<?php

namespace App\Ai\Middleware;

use App\Models\User;
use App\Services\Statements\AiUsage;
use Closure;
use Laravel\Converse\BotEvents\Message;
use Laravel\Converse\Contracts\BotEvent;
use Laravel\Converse\Markdown;

/**
 * Runs before the assistant answers a message. Over the plan's limits (or
 * with an overlong message) it replies with why and drops the message, so
 * the model is never called; otherwise it counts the message.
 */
class EnsureAssistantAllowance
{
    /** Enough for any question; stops whole statements being pasted in to read. */
    public const MAX_MESSAGE_LENGTH = 2000;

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

        if ($refusal = $this->usage->chatRefusal($user)) {
            $event->thread()->send(Markdown::make($refusal.' [See plans](/settings/billing)'));

            return null;
        }

        $this->usage->startChatTurn($user);

        return $next($event);
    }
}
