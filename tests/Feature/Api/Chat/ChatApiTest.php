<?php

use App\Ai\Agents\Assistant;
use App\Ai\Web\AssistantChats;
use App\Models\ChatTurn;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create(['base_currency' => 'NGN']);
    Sanctum::actingAs($this->user);
});

function apiChatSend(string $text, ?string $threadId = null)
{
    return test()->postJson('/converse/assistant/mobile', array_filter([
        'threadId' => $threadId,
        'messages' => [['id' => (string) Str::uuid(), 'role' => 'user', 'content' => $text]],
    ]));
}

function apiChatText(array $chat): string
{
    return collect($chat['messages'])->pluck('content')->flatten()->implode(' ');
}

test('the app opens a chat, sends a message with its bearer token and reads the answer', function () {
    Assistant::fake(['You spent ₦4,500 on food.']);

    $chat = $this->getJson('/api/v1/chats/current')
        ->assertOk()
        ->assertJsonPath('data.chat.endpoint', '/converse/assistant/mobile')
        ->assertJsonPath('data.allowance.used', 0)
        ->json('data.chat');

    apiChatSend('How much on food?', $chat['threadId'])->assertAccepted();

    Assistant::assertPrompted('How much on food?');
    expect(ChatTurn::where('user_id', $this->user->id)->count())->toBe(1);

    $reopened = $this->getJson('/api/v1/chats/current')
        ->assertOk()
        ->assertJsonPath('data.chat.threadId', $chat['threadId'])
        ->assertJsonPath('data.allowance.used', 1)
        ->json('data.chat');
    expect(apiChatText($reopened))->toContain('You spent ₦4,500 on food.');
});

test('the chat endpoints need a bearer token', function () {
    app('auth')->forgetGuards();

    $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/chats/current')->assertUnauthorized();
    $this->withHeaders(['Authorization' => ''])->postJson('/converse/assistant/mobile', [
        'messages' => [['id' => 'message-1', 'role' => 'user', 'content' => 'Hello']],
    ])->assertUnauthorized();
});

test('a new chat starts empty, and past chats are listed and reopened', function () {
    Assistant::fake(['Hi Ada.', 'You spent ₦4,500.']);

    $first = $this->getJson('/api/v1/chats/current')->json('data.chat.threadId');
    apiChatSend('Hello', $first)->assertAccepted();
    $this->travel(1)->minutes();

    $second = $this->postJson('/api/v1/chats')
        ->assertCreated()
        ->assertJsonPath('data.chat.messages', [])
        ->json('data.chat.threadId');
    expect($second)->not->toBe($first);
    apiChatSend('What did I spend?', $second)->assertAccepted();

    $this->getJson('/api/v1/chats')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.1.id', $first)
        ->assertJsonPath('data.1.title', 'Hello')
        ->assertJsonStructure(['data' => [['id', 'title', 'lastAt']]]);

    $opened = $this->getJson("/api/v1/chats/{$first}")
        ->assertOk()
        ->assertJsonPath('data.chat.threadId', $first)
        ->json('data.chat');
    expect(apiChatText($opened))->toContain('Hi Ada.');
});

test('a long-idle chat is not continued', function () {
    Assistant::fake(['Hi Ada.']);
    $first = $this->getJson('/api/v1/chats/current')->json('data.chat.threadId');
    apiChatSend('Hello', $first)->assertAccepted();

    $this->travel(AssistantChats::FRESH_AFTER_HOURS + 1)->hours();

    $this->getJson('/api/v1/chats/current')->assertOk()->assertJsonPath('data.chat.messages', []);
});

test('someone else\'s chat, or a web chat, is not found', function () {
    Assistant::fake(['Hi Ada.']);
    $thread = $this->getJson('/api/v1/chats/current')->json('data.chat.threadId');
    apiChatSend('Hello', $thread)->assertAccepted();

    $this->getJson('/api/v1/chats/'.Str::uuid())->assertNotFound();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/chats/{$thread}")->assertNotFound();
    $this->getJson('/api/v1/chats')->assertOk()->assertJsonCount(0, 'data');
});

test('over the plan\'s allowance the assistant explains instead of calling the model', function () {
    Plan::where('slug', 'free')->update(['chat_messages_per_month' => 1]);
    ChatTurn::create(['user_id' => $this->user->id]);
    Assistant::fake(['should not be sent']);

    $thread = $this->getJson('/api/v1/chats/current')
        ->assertJsonPath('data.allowance.limit', 1)
        ->json('data.chat.threadId');
    apiChatSend('Hello', $thread)->assertAccepted();

    Assistant::assertNeverPrompted();
    expect(apiChatText($this->getJson('/api/v1/chats/current')->json('data.chat')))->toContain('assistant messages in your Free plan');
});

test('an unverified user cannot chat', function () {
    Sanctum::actingAs(User::factory()->unverified()->create());

    $this->getJson('/api/v1/chats/current')->assertForbidden();
    apiChatSend('Hello')->assertForbidden();
});
