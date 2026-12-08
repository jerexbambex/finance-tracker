<?php

namespace App\Http\Controllers;

use App\Ai\Web\AssistantChats;
use App\Ai\Web\AssistantWebChat;
use App\Models\User;
use App\Services\AiUsage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Converse\Facades\Converse;
use Laravel\Converse\Models\Run;

/**
 * The finance assistant page: the current chat, and past chats to reopen.
 *
 * Every message re-sends the chat's recent history to the model, so a chat
 * picked up after a break starts fresh: the old one stays in the list, but
 * its history stops costing tokens on every question.
 */
class AssistantController extends Controller
{
    /** A chat with no messages for this long is not continued. */
    public const FRESH_AFTER_HOURS = 3;

    public function show(Request $request, AssistantChats $chats, AiUsage $usage, ?string $thread = null)
    {
        $user = $request->user();

        if ($thread !== null) {
            abort_unless($chats->owns($user, $thread), 404);
            $request->attributes->set(AssistantWebChat::REQUEST_ATTRIBUTE, $thread);
        }

        $fresh = $thread === null && ($request->session()->has('new_conversation') || $this->idle($user));
        $plan = $user->plan();

        return Inertia::render('chat', [
            'chat' => Converse::chat(AssistantChats::BOT, new: $fresh),
            'chats' => $chats->for($user),
            'allowance' => [
                'plan' => $plan->name,
                'free' => $plan->isFree(),
                'used' => $usage->chatMessagesThisMonth($user),
                'limit' => $plan->chat_messages_per_month,
            ],
        ]);
    }

    public function new()
    {
        return to_route('chat')->with('new_conversation', true);
    }

    /** The user's last message to the assistant was long enough ago to start over. */
    private function idle(User $user): bool
    {
        // Each message the user sends is a run on their chat thread.
        $last = Run::query()
            ->whereHas('thread', fn ($q) => $q->where('bot', AssistantChats::BOT)
                ->where('connection', 'web')
                ->where('channel', AssistantChats::channel($user)))
            ->max('created_at');

        return $last !== null && now()->subHours(self::FRESH_AFTER_HOURS)->greaterThan($last);
    }
}
