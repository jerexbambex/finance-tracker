<?php

use App\Ai\Agents\Assistant;
use App\Ai\Middleware\EnsureAssistantAllowance;
use App\Ai\Tools\AddTransaction;
use App\Ai\Tools\BudgetStatus;
use App\Ai\Tools\CreateBudget;
use App\Ai\Tools\FindTransactions;
use App\Ai\Tools\ListAccounts;
use App\Ai\Tools\SpendingSummary;
use App\Ai\Web\AssistantChats;
use App\Http\Controllers\AssistantController;
use App\Models\Account;
use App\Models\AiUsageRecord;
use App\Models\Budget;
use App\Models\Category;
use App\Models\ChatTurn;
use App\Models\Plan;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AiUsage;
use App\Services\BudgetAlerts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Tools\Request;
use Laravel\Converse\Enums\RunStatus;
use Laravel\Converse\Events\WebTurnFinished;
use Laravel\Converse\Facades\Converse;
use Laravel\Converse\Thread;

beforeEach(function () {
    $this->user = User::factory()->create(['base_currency' => 'NGN', 'timezone' => 'Africa/Lagos']);
    $this->account = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'GTBank', 'currency' => 'NGN', 'balance' => 100000]);
    $this->food = Category::create(['user_id' => $this->user->id, 'name' => 'Food', 'type' => 'expense', 'is_active' => true]);
});

function assistantTool(string $class, array $arguments): array
{
    $tool = new $class(test()->user);

    return json_decode((string) $tool->handle(new Request($arguments)), true) ?? ['text' => (string) $tool->handle(new Request($arguments))];
}

function assistantSpend(User $user, Account $account, float $amount, string $date, ?Category $category = null, array $extra = []): Transaction
{
    return Transaction::create([
        'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category?->id, 'type' => 'expense',
        'amount' => $amount, 'currency' => $account->currency, 'description' => 'Shoprite', 'transaction_date' => $date, ...$extra,
    ]);
}

// ── Tools only ever see the chatting user's records ─────────────────────────

test('tools never show another user’s accounts or transactions', function () {
    $other = User::factory()->create();
    $theirs = Account::factory()->create(['user_id' => $other->id, 'name' => 'Not yours']);
    assistantSpend($other, $theirs, 999, now()->toDateString());
    assistantSpend($this->user, $this->account, 4500, now()->toDateString(), $this->food);

    expect(collect(assistantTool(ListAccounts::class, [])['accounts'])->pluck('name')->all())->toBe(['GTBank']);

    $found = assistantTool(FindTransactions::class, ['account_id' => $theirs->id]);
    expect($found['transactions'])->toBe([]);

    $mine = assistantTool(FindTransactions::class, []);
    expect($mine['transactions'])->toHaveCount(1)
        ->and($mine['transactions'][0]['amount'])->toBe(4500.0)
        ->and($mine['transactions'][0]['category'])->toBe('Food');
});

test('the spending summary keeps currencies apart and leaves out transfers', function () {
    $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'balance' => 0]);
    assistantSpend($this->user, $this->account, 4500, '2026-11-10', $this->food);
    assistantSpend($this->user, $usd, 12.5, '2026-11-11', $this->food);
    assistantSpend($this->user, $this->account, 50000, '2026-11-12', null, ['transfer_group_id' => (string) Str::uuid()]);

    $summary = collect(assistantTool(SpendingSummary::class, ['from' => '2026-11-01', 'to' => '2026-11-30'])['by_currency'])->keyBy('currency');

    expect($summary['NGN']['spent'])->toBe(4500.0)
        ->and($summary['NGN']['spending_by_category'][0]['category'])->toBe('Food')
        ->and($summary['USD']['spent'])->toBe(12.5);
});

test('budget status reports what is spent and left this month', function () {
    $this->travelTo('2026-12-15 12:00');
    Budget::create(['user_id' => $this->user->id, 'category_id' => $this->food->id, 'amount' => 20000, 'currency' => 'NGN', 'period_type' => 'monthly', 'period_year' => 2026, 'period_month' => 12, 'is_active' => true]);
    assistantSpend($this->user, $this->account, 5000, '2026-12-03', $this->food);

    $budget = assistantTool(BudgetStatus::class, [])['budgets'][0];

    expect($budget['category'])->toBe('Food')
        ->and($budget['spent'])->toBe(5000.0)
        ->and($budget['left'])->toBe(15000.0)
        ->and($budget['percent_used'])->toEqual(25);
});

// ── Changes need the user's approval and are checked again when made ───────

test('adding a transaction asks for approval with exactly what will be saved', function () {
    $approval = (new AddTransaction($this->user))->shouldRequestApproval(new Request([
        'account_id' => $this->account->id, 'type' => 'expense', 'amount' => 4500, 'description' => 'Shoprite', 'date' => '2026-12-03', 'category_id' => $this->food->id,
    ]));

    expect($approval)->not->toBeNull()
        ->and($approval->reason)->toBe('Add an expense of NGN 4,500.00, “Shoprite”, to GTBank on 2026-12-03, filed under Food.');
    expect((new CreateBudget($this->user))->shouldRequestApproval(new Request(['category_id' => $this->food->id, 'amount' => 20000, 'period' => 'monthly'])))
        ->not->toBeNull();
});

test('an approved transaction is saved through the normal path and moves the balance', function () {
    $result = assistantTool(AddTransaction::class, ['account_id' => $this->account->id, 'type' => 'expense', 'amount' => 4500, 'description' => 'Shoprite', 'category_id' => $this->food->id]);

    expect($result['saved'])->toBeTrue()
        ->and($result['account_balance'])->toBe(95500.0);
    $transaction = Transaction::find($result['id']);
    expect($transaction->user_id)->toBe($this->user->id)
        ->and($transaction->currency)->toBe('NGN')
        ->and($transaction->transaction_date->toDateString())->toBe(now('Africa/Lagos')->toDateString());
});

test('a budget alert that fails to send does not turn a saved transaction into a failure', function () {
    $this->mock(BudgetAlerts::class)->shouldReceive('checkCategory')->andThrow(new RuntimeException('mail down'));

    $result = assistantTool(AddTransaction::class, ['account_id' => $this->account->id, 'type' => 'expense', 'amount' => 4500, 'description' => 'Shoprite']);

    expect($result['saved'])->toBeTrue()
        ->and(Transaction::count())->toBe(1);
});

test('a transaction for another user’s account or a mismatched category is refused', function () {
    $theirs = Account::factory()->create(['user_id' => User::factory()->create()->id]);
    $salary = Category::create(['user_id' => $this->user->id, 'name' => 'Salary', 'type' => 'income', 'is_active' => true]);

    expect(assistantTool(AddTransaction::class, ['account_id' => $theirs->id, 'type' => 'expense', 'amount' => 10, 'description' => 'x'])['text'])->toStartWith('Not saved')
        ->and(assistantTool(AddTransaction::class, ['account_id' => $this->account->id, 'type' => 'expense', 'amount' => 10, 'description' => 'x', 'category_id' => $salary->id])['text'])->toStartWith('Not saved');
    expect(Transaction::count())->toBe(0);
});

test('a budget is created once per category and period', function () {
    $args = ['category_id' => $this->food->id, 'amount' => 20000, 'period' => 'monthly'];

    expect(assistantTool(CreateBudget::class, $args)['saved'])->toBeTrue()
        ->and(assistantTool(CreateBudget::class, $args)['text'])->toStartWith('Not saved');
    expect(Budget::sole()->currency)->toBe('NGN');
});

// ── Chat, plan limits and usage ─────────────────────────────────────────────

test('the assistant page renders in the app', function () {
    $this->actingAs($this->user)->get('/chat')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('chat')->has('chat'));
});

test('a message is answered and counted against the plan', function () {
    Assistant::fake(['You spent ₦4,500 on food.']);

    $this->actingAs($this->user)
        ->postJson('/converse/assistant/web', ['messages' => [['id' => 'message-1', 'role' => 'user', 'content' => 'How much on food?']]])
        ->assertAccepted();

    Assistant::assertPrompted('How much on food?');
    expect(ChatTurn::where('user_id', $this->user->id)->count())->toBe(1);
    expect(collect(Converse::chat('assistant')->toArray()['messages'])->pluck('content')->implode(' '))
        ->toContain('You spent ₦4,500 on food.');
});

test('over the plan’s message allowance, the assistant explains instead of calling the model', function () {
    Plan::where('slug', 'free')->update(['chat_messages_per_month' => 1]);
    ChatTurn::create(['user_id' => $this->user->id]);
    Assistant::fake(['should not be sent']);

    $this->actingAs($this->user)
        ->postJson('/converse/assistant/web', ['messages' => [['id' => 'message-1', 'role' => 'user', 'content' => 'Hello']]])
        ->assertAccepted();

    Assistant::assertNeverPrompted();
    expect(collect(Converse::chat('assistant')->toArray()['messages'])->pluck('content')->implode(' '))
        ->toContain('assistant messages in your Free plan');
});

test('a message too long to be a question is turned away without calling the model', function () {
    Assistant::fake(['should not be sent']);

    $this->actingAs($this->user)
        ->postJson('/converse/assistant/web', ['messages' => [['id' => 'message-1', 'role' => 'user', 'content' => str_repeat('a', EnsureAssistantAllowance::MAX_MESSAGE_LENGTH + 1)]]])
        ->assertAccepted();

    Assistant::assertNeverPrompted();
    expect(ChatTurn::count())->toBe(0);
});

test('files cannot be sent to the assistant', function () {
    $this->actingAs($this->user)
        ->post('/converse/assistant/web', [
            'messages' => [['id' => 'message-1', 'role' => 'user', 'content' => 'Read this']],
            'files' => [UploadedFile::fake()->createWithContent('statement.pdf', '%PDF-1.7')],
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

test('every model call the assistant makes is recorded and counts toward the shared AI allowance', function () {
    $usage = app(AiUsage::class);

    event(new StepCompleted(
        'invocation-1', 0, new Assistant($this->user), Mockery::mock(TextProvider::class), 'claude-haiku-5-5', false,
        new StepResponse('', [], FinishReason::Stop, new TextUsage(20000, 1000, cacheReadInputTokens: 15000), new Meta('anthropic', 'claude-haiku-5-5')),
        12.0,
    ));

    $record = AiUsageRecord::sole();
    expect($record->feature)->toBe('assistant')
        ->and($record->user_id)->toBe($this->user->id)
        ->and($record->cache_read_tokens)->toBe(15000)
        // 5,000 uncached + 15,000 × 0.1 = 6,500 input-equivalents × $0.10/M, + 1,000 × $0.50/M = $0.00115
        ->and($record->cost_micros)->toBe(1150)
        ->and($usage->spentThisMonth($this->user))->toBe(1150)
        ->and($usage->summary($this->user)['tokens']['assistant']['input_tokens'])->toBe(20000);

    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => 0]);
    // The plan's messages are promised: a used-up allowance doesn't take them away.
    expect($usage->chatRefusal($this->user->fresh()))->toBeNull()
        ->and($usage->insightsRefusal($this->user->fresh()))->toContain('AI allowance');

    // With unlimited messages, the allowance is what holds the assistant.
    Plan::where('slug', 'free')->update(['chat_messages_per_month' => null]);
    expect($usage->chatRefusal($this->user->fresh()))->toContain('AI allowance');
});

test('a chat is continued after a short break but starts fresh after a long one', function () {
    Assistant::fake(['Hi Ada.', 'Hello again.']);
    $this->actingAs($this->user)
        ->postJson('/converse/assistant/web', ['messages' => [['id' => 'message-1', 'role' => 'user', 'content' => 'Hello']]])
        ->assertAccepted();

    $messagesOnPage = fn () => $this->actingAs($this->user)->get('/chat')->assertOk()->inertiaProps('chat.messages.data');

    $this->travel(2)->hours();
    expect($messagesOnPage())->not->toBeEmpty();

    $this->travel(AssistantController::FRESH_AFTER_HOURS)->hours();
    expect($messagesOnPage())->toBeEmpty();
});

test('the user can start a new chat at any time', function () {
    Assistant::fake(['Hi Ada.']);
    $this->actingAs($this->user)
        ->postJson('/converse/assistant/web', ['messages' => [['id' => 'message-1', 'role' => 'user', 'content' => 'Hello']]])
        ->assertAccepted();

    // The flag is flashed for the page the redirect lands on.
    expect($this->actingAs($this->user)->followingRedirects()->post('/chat/new')->assertOk()->inertiaProps('chat.messages.data'))->toBeEmpty();
});

test('past chats are listed, titled by their first question, and can be reopened', function () {
    Assistant::fake(['Hi Ada.', 'You spent ₦4,500.']);
    $send = fn (string $text) => $this->actingAs($this->user)
        ->postJson('/converse/assistant/web', ['messages' => [['id' => (string) Str::uuid(), 'role' => 'user', 'content' => $text]]])
        ->assertAccepted();

    $send('Hello');
    $first = $this->actingAs($this->user)->get('/chat')->inertiaProps('chat.threadId');

    $second = $this->actingAs($this->user)->withSession(['new_conversation' => true])->get('/chat')->inertiaProps('chat.threadId');
    expect($second)->not->toBe($first);
    $send('What did I spend?');

    $chats = $this->actingAs($this->user)->get('/chat')->inertiaProps('chats');
    expect(collect($chats)->pluck('id'))->toContain($first)
        ->and(collect($chats)->firstWhere('id', $first)['title'])->toBe('Hello')
        ->and($chats)->toHaveCount(2);

    // Reopening shows that chat's messages.
    $page = $this->actingAs($this->user)->get("/chat/{$first}")->assertOk();
    expect($page->inertiaProps('chat.threadId'))->toBe($first)
        ->and($page->inertiaProps('chat.messages.data'))->not->toBeEmpty();
});

test('a chat belonging to someone else cannot be opened', function () {
    Assistant::fake(['Hi Ada.']);
    $this->actingAs($this->user)
        ->postJson('/converse/assistant/web', ['messages' => [['id' => 'message-1', 'role' => 'user', 'content' => 'Hello']]])
        ->assertAccepted();
    $thread = $this->actingAs($this->user)->get('/chat')->inertiaProps('chat.threadId');

    $this->actingAs(User::factory()->create())->get("/chat/{$thread}")->assertNotFound();
    $this->actingAs($this->user)->get('/chat/'.Str::uuid())->assertNotFound();
});

test('new chats are titled without an extra model call', function () {
    expect(config('ai.conversations.generate_title'))->toBeFalse();
});

test('a message that fails is given back, but what it cost still counts', function () {
    $usage = app(AiUsage::class);
    $run = (string) Str::uuid7();
    $usage->startChatTurn($this->user)->update(['run_id' => $run]);
    $usage->record($this->user, 'assistant', 'claude-haiku-5-5', 1000, 100);
    $thread = new Thread('web', AssistantChats::channel($this->user), (string) Str::uuid7(), directMessage: true, bot: 'assistant');

    event(new WebTurnFinished($thread, $run, RunStatus::Completed));
    expect($usage->chatMessagesThisMonth($this->user))->toBe(1);

    // Another run failing is none of this message's business.
    event(new WebTurnFinished($thread, (string) Str::uuid7(), RunStatus::Failed));
    expect($usage->chatMessagesThisMonth($this->user))->toBe(1);

    event(new WebTurnFinished($thread, $run, RunStatus::Failed));
    expect($usage->chatMessagesThisMonth($this->user))->toBe(0)
        ->and($usage->spentThisMonth($this->user))->toBeGreaterThan(0);
});

test('the assistant records a refund of a purchase through the same checks as the forms', function () {
    $purchase = assistantSpend($this->user, $this->account, 5000, '2026-12-01', $this->food);

    expect((new AddTransaction($this->user))->shouldRequestApproval(new Request([
        'account_id' => $this->account->id, 'type' => 'refund', 'amount' => 2000, 'description' => 'Refund', 'date' => '2026-12-03', 'refund_of_id' => $purchase->id,
    ]))->reason)->toContain('as a refund of');

    $result = assistantTool(AddTransaction::class, ['account_id' => $this->account->id, 'type' => 'refund', 'amount' => 2000, 'description' => 'Refund', 'date' => '2026-12-03', 'refund_of_id' => $purchase->id]);
    expect($result['saved'])->toBeTrue()
        ->and(Transaction::find($result['id'])->category_id)->toBe($this->food->id);

    $over = assistantTool(AddTransaction::class, ['account_id' => $this->account->id, 'type' => 'refund', 'amount' => 3500, 'description' => 'Refund', 'date' => '2026-12-03', 'refund_of_id' => $purchase->id]);
    expect($over['text'])->toStartWith('Not saved: Only NGN 3,000.00');
});

test('an account with an unverified email cannot use the assistant', function () {
    Assistant::fake(['Hello']);
    $unverified = User::factory()->unverified()->create();

    $this->actingAs($unverified)
        ->postJson('/converse/assistant/web', ['messages' => [['id' => 'message-1', 'role' => 'user', 'content' => 'Hello']]])
        ->assertForbidden();

    expect(ChatTurn::where('user_id', $unverified->id)->count())->toBe(0);
});
