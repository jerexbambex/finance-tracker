<?php

namespace App\Http\Controllers\Api;

use App\Ai\Web\AssistantChats;
use App\Ai\Web\AssistantWebChat;
use App\Models\User;
use App\Services\AiUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Converse\Facades\Converse;

/**
 * Opens assistant chats for the mobile app. Messages themselves go through
 * Converse's own endpoints on the "mobile" connection (the `endpoint` and
 * `streamEndpoint` each chat returns), signed in with the same bearer token.
 */
class ChatController extends ApiController
{
    public const CONNECTION = 'mobile';

    public function __construct(private AssistantChats $chats, private AiUsage $usage) {}

    /** The user's past chats, newest first. */
    public function index(Request $request): JsonResponse
    {
        return response()->apiSuccess($this->chats->for($request->user(), self::CONNECTION)->map(fn (array $chat) => [
            'id' => $chat['id'],
            'title' => $chat['title'],
            'lastAt' => $chat['last_at'],
        ])->values());
    }

    /** The chat to continue: the latest one, or a fresh one after a few idle hours. */
    public function current(Request $request): JsonResponse
    {
        return $this->open($request->user(), new: $this->chats->idle($request->user(), self::CONNECTION));
    }

    /** Starts a new chat. */
    public function store(Request $request): JsonResponse
    {
        return $this->open($request->user(), new: true, status: 201);
    }

    /** Reopens a past chat. */
    public function show(Request $request, string $chat): JsonResponse
    {
        abort_unless($this->chats->owns($request->user(), $chat, self::CONNECTION), 404);
        $request->attributes->set(AssistantWebChat::REQUEST_ATTRIBUTE, $chat);

        return $this->open($request->user(), new: false);
    }

    private function open(User $user, bool $new, int $status = 200): JsonResponse
    {
        $plan = $user->plan();

        return response()->apiSuccess([
            'chat' => Converse::chat(AssistantChats::BOT, new: $new, connection: self::CONNECTION)->toArray(),
            'allowance' => [
                'plan' => $plan->name,
                'used' => $this->usage->chatMessagesThisMonth($user),
                'limit' => $plan->chat_messages_per_month,
            ],
        ], status: $status);
    }
}
