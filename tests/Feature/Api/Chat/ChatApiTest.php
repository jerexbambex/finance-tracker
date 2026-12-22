<?php

use App\Ai\Agents\Assistant;
use App\Ai\Web\AssistantChats;
use App\Models\Account;
use App\Models\ChatTurn;
use App\Models\Plan;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Converse\Contracts\RunStore;
use Laravel\Converse\Enums\RunStatus;
use Laravel\Converse\Models\Run;
use Laravel\Converse\Storage\DatabaseRunStore;
use Laravel\Converse\Thread;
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

// ── The message limit ───────────────────────────────────────────────────────

function apiChatAllowance(): array
{
    return test()->getJson('/api/v1/chats/current')->json('data.allowance');
}

/** Asks for an expense; the assistant proposes it and waits. Returns the chat, with its open approval. */
function apiChatProposesExpense(mixed $afterwards = 'Saved it.'): array
{
    $account = Account::factory()->create(['user_id' => test()->user->id, 'currency' => 'NGN']);
    Assistant::fake([
        new ToolCall('call-1', 'AddTransaction', ['account_id' => $account->id, 'type' => 'expense', 'amount' => 4500, 'description' => 'Shoprite']),
        $afterwards,
    ]);

    apiChatSend('Add 4500 at Shoprite', test()->getJson('/api/v1/chats/current')->json('data.chat.threadId'))->assertAccepted();

    $chat = test()->getJson('/api/v1/chats/current')->json('data.chat');
    expect($chat['interrupts'])->toHaveCount(1);

    return $chat;
}

function apiChatDecide(array $chat, bool $approved, array $extra = [])
{
    return test()->postJson('/converse/assistant/mobile', [
        'threadId' => $chat['threadId'],
        'resume' => [['interruptId' => $chat['interrupts'][0]['id'], 'status' => 'resolved', 'payload' => ['approved' => $approved]]],
        ...$extra,
    ]);
}

test('a message sent while another device sends the last one is refused', function () {
    Plan::where('slug', 'free')->update(['chat_messages_per_month' => 1]);
    Assistant::fake(['should not be sent']);
    $thread = $this->getJson('/api/v1/chats/current')->json('data.chat.threadId');

    // The other device is mid-send: it counts its message while this one waits its turn.
    $otherDevice = Cache::lock("chat-turns:{$this->user->id}", 10);
    $otherDevice->get();
    Sleep::fake();
    Sleep::whenFakingSleep(function () use ($otherDevice) {
        ChatTurn::create(['user_id' => $this->user->id]);
        $otherDevice->release();
    });

    apiChatSend('Hello', $thread)->assertAccepted();

    Assistant::assertNeverPrompted();
    expect(apiChatAllowance())->toMatchArray(['used' => 1, 'limit' => 1]);
});

test('approving or rejecting a change doesn\'t use a message, even with none left', function (bool $approved) {
    Plan::where('slug', 'free')->update(['chat_messages_per_month' => 1]);
    $chat = apiChatProposesExpense();
    expect(apiChatAllowance())->toMatchArray(['used' => 1, 'limit' => 1]);

    apiChatDecide($chat, $approved)->assertAccepted();

    expect(Transaction::count())->toBe($approved ? 1 : 0)
        ->and(apiChatAllowance()['used'])->toBe(1)
        ->and($this->getJson('/api/v1/chats/current')->json('data.chat.interrupts'))->toBe([]);

    // The next question is still refused.
    apiChatSend('And now?', $chat['threadId'])->assertAccepted();
    Assistant::assertNotPrompted('And now?');
})->with(['approve' => true, 'reject' => false]);

test('an approval can\'t carry a free message', function () {
    $chat = apiChatProposesExpense();
    $question = ['messages' => [['id' => (string) Str::uuid(), 'role' => 'user', 'content' => 'What did I spend?']]];

    // Answering something that isn't waiting, or nothing at all, gets nowhere.
    apiChatDecide(['interrupts' => [['id' => 'made-up']]] + $chat, true, $question)->assertConflict();
    foreach ([[], null, [['interruptId' => 'made-up']]] as $empty) {
        $this->postJson('/converse/assistant/mobile', ['threadId' => $chat['threadId'], 'resume' => $empty, ...$question])->assertUnprocessable();
    }

    // With a real answer, the message beside it is ignored.
    apiChatDecide($chat, true, $question)->assertAccepted();
    Assistant::assertNotPrompted('What did I spend?');
    expect(apiChatText($this->getJson('/api/v1/chats/current')->json('data.chat')))->not->toContain('What did I spend?');
});

test('with messages left, a used-up AI allowance doesn\'t stop the assistant', function () {
    // PDF reads and receipt scans spend the same allowance.
    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => 0]);
    Assistant::fake(['Hi Ada.']);
    $thread = $this->getJson('/api/v1/chats/current')->json('data.chat.threadId');

    apiChatSend('Hello', $thread)->assertAccepted();

    Assistant::assertPrompted('Hello');
    expect(apiChatText($this->getJson('/api/v1/chats/current')->json('data.chat')))->toContain('Hi Ada.')
        ->and(apiChatAllowance()['used'])->toBe(1);
});

test('an approval goes ahead when the AI allowance is used up, as its message was counted', function () {
    $chat = apiChatProposesExpense();
    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => 0]);
    Sanctum::actingAs($this->user->fresh());

    apiChatDecide($chat, true)->assertAccepted();

    $after = $this->getJson('/api/v1/chats/current')->json('data.chat');
    expect(Transaction::count())->toBe(1)
        ->and(apiChatText($after))->toContain('Saved it.')
        ->and($after['interrupts'])->toHaveCount(0);
});

test('the app-wide ceiling still pauses the assistant', function () {
    config(['services.anthropic.monthly_budget_usd' => 0]);
    Assistant::fake(['should not be sent']);
    $thread = $this->getJson('/api/v1/chats/current')->json('data.chat.threadId');

    apiChatSend('Hello', $thread)->assertAccepted();

    Assistant::assertNeverPrompted();
    expect(apiChatText($this->getJson('/api/v1/chats/current')->json('data.chat')))
        ->toContain('The assistant is paused until next month');
});

test('with unlimited messages, an approval still needs the month\'s AI allowance, and waits when there is none', function () {
    $chat = apiChatProposesExpense();
    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => 0, 'chat_messages_per_month' => null]);
    Sanctum::actingAs($this->user->fresh());

    apiChatDecide($chat, true)->assertAccepted();

    $after = $this->getJson('/api/v1/chats/current')->json('data.chat');
    expect(Transaction::count())->toBe(0)
        ->and(apiChatText($after))->toContain('AI allowance')
        ->and($after['interrupts'])->toHaveCount(1);
});

test('a message that fails is given back', function () {
    Assistant::fake(fn (string $prompt) => $prompt === 'Hello' ? 'Hi Ada.' : throw new RuntimeException('provider down'));
    $thread = $this->getJson('/api/v1/chats/current')->json('data.chat.threadId');

    apiChatSend('Hello', $thread)->assertAccepted();
    apiChatSend('What did I spend?', $thread)->assertAccepted();

    expect(apiChatAllowance()['used'])->toBe(1);
});

test('an approval that fails doesn\'t give back the message that was answered', function () {
    $chat = apiChatProposesExpense(fn () => throw new RuntimeException('provider down'));

    apiChatDecide($chat, true)->assertAccepted();

    expect(Run::latest('id')->first()->status)->toBe(RunStatus::Failed)
        ->and(apiChatAllowance()['used'])->toBe(1);
});

test('a message the chat turns away isn\'t counted', function () {
    Assistant::fake(['should not be sent']);
    $thread = $this->getJson('/api/v1/chats/current')->json('data.chat.threadId');

    // Another send to this chat got in first, after this one was let through.
    $this->app->bind(RunStore::class, fn () => new class extends DatabaseRunStore
    {
        public function claim(Thread $thread, string $runId, int $timeoutSeconds, ?string $messageId = null): bool
        {
            return false;
        }
    });

    apiChatSend('Hello', $thread)->assertConflict();

    Assistant::assertNeverPrompted();
    expect(apiChatAllowance()['used'])->toBe(0);
});
