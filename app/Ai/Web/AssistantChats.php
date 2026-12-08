<?php

namespace App\Ai\Web;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The user's past chats with the assistant, for the history panel. A chat
 * is a Converse web thread on the user's channel; its title is the AI SDK
 * conversation's (the first question, shortened).
 */
class AssistantChats
{
    public const BOT = 'assistant';

    private const LIMIT = 50;

    /**
     * @return Collection<int, array{id: string, title: string, last_at: string}>
     */
    public function for(User $user): Collection
    {
        return DB::table('converse_threads as t')
            ->join('converse_runs as r', 'r.thread_id', '=', 't.id')
            ->leftJoin('agent_conversations as c', 'c.id', '=', 't.agent_conversation_id')
            ->where('t.bot', self::BOT)
            ->where('t.connection', 'web')
            ->where('t.channel', self::channel($user))
            ->groupBy('t.id', 't.external_id', 'c.title')
            ->selectRaw('t.external_id, c.title, max(r.created_at) as last_at')
            ->orderByDesc('last_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn ($row) => [
                'id' => self::threadId($row->external_id),
                'title' => filled($row->title) ? $row->title : 'New chat',
                'last_at' => (string) $row->last_at,
            ]);
    }

    /** Whether the chat exists and belongs to the user. */
    public function owns(User $user, string $threadId): bool
    {
        return DB::table('converse_threads')
            ->where('bot', self::BOT)
            ->where('connection', 'web')
            ->where('channel', self::channel($user))
            ->where('external_id', rawurlencode(self::channel($user)).':'.rawurlencode($threadId))
            ->exists();
    }

    /** Converse's channel for a signed-in user's web chats. */
    public static function channel(User $user): string
    {
        return $user->getMorphClass().':'.$user->getKey();
    }

    /** Web thread external ids are "{owner}:{thread id}". */
    private static function threadId(string $externalId): string
    {
        return rawurldecode(substr($externalId, strrpos($externalId, ':') + 1));
    }
}
