<?php

namespace App\Ai\Agents;

use App\Ai\Contracts\MetersUsage;
use App\Ai\Tools\AddTransaction;
use App\Ai\Tools\BudgetStatus;
use App\Ai\Tools\CreateBudget;
use App\Ai\Tools\FindTransactions;
use App\Ai\Tools\ListAccounts;
use App\Ai\Tools\ListCategories;
use App\Ai\Tools\SpendingSummary;
use App\Models\AiUsageRecord;
use App\Models\User;
use Laravel\Ai\Attributes\CacheToolDefinitions;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Middleware\Stop;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Promptable;

/**
 * The finance assistant on /chat. It answers from the user's own records
 * through tools scoped to that user, and can add transactions and budgets
 * only after the user approves each one in the chat.
 *
 * Usage is recorded per model call (see RecordAgentUsage) against the
 * plan's monthly allowance; EnsureAssistantAllowance refuses a message
 * before it starts once that's used up.
 */
#[MaxSteps(8)]
#[MaxTokens(2048)]
#[Timeout(55)]
#[CacheToolDefinitions]
class Assistant implements Agent, Conversational, HasMiddleware, HasProviderOptions, HasTools, MetersUsage
{
    use Promptable, RemembersConversations;

    /** A message stops calling the model once its steps together have used this many input tokens. */
    public const MAX_INPUT_TOKENS_PER_TURN = 40000;

    public function __construct(public ?User $user = null) {}

    public function usageOwner(): ?User
    {
        return $this->user;
    }

    public function usageFeature(): string
    {
        return AiUsageRecord::ASSISTANT;
    }

    public function provider(): string
    {
        return 'anthropic';
    }

    public function model(): string
    {
        return (string) config('services.anthropic.chat_model');
    }

    public function instructions(): string
    {
        $user = $this->user;
        $today = now($user?->timezone ?: config('app.timezone'));

        return <<<MD
        You are Penniepal's finance assistant, helping {$user?->name} understand and keep their personal finances up to date.

        Today is {$today->format('l, j F Y')} ({$today->toDateString()}). The user's base currency is {$user?->base_currency}.

        How to work:
        - Answer from the user's records using your tools. Never guess or invent balances, totals, transactions or ids.
        - Work out exact dates for phrases like "last month" or "this week" from today's date before calling a tool.
        - Amounts belong to a currency. Never add amounts in different currencies together; report them separately.
        - To record a transaction or set a budget, use AddTransaction or CreateBudget. Find account and category ids first with ListAccounts and ListCategories. The user approves each change in the chat, so don't ask "shall I?" first; if they decline, don't retry.
        - Only say something was saved when the tool result says so.
        - Ask one short question when something needed is missing or ambiguous, such as which account.
        - You can't see bank statements or files. To import a statement, point the user to Import on the Transactions page.
        - Stay on the user's finances and how to use Penniepal. You aren't a licensed financial adviser: don't recommend specific investments, but general budgeting and saving tips are fine.

        Style: short and plain. Format money with its currency, like ₦4,500.00 or $12.50. Use a short list or table when comparing several numbers.
        MD;
    }

    public function tools(): iterable
    {
        if (! $this->user) {
            return [];
        }

        return [
            new ListAccounts($this->user),
            new ListCategories($this->user),
            new FindTransactions($this->user),
            new SpendingSummary($this->user),
            new BudgetStatus($this->user),
            new AddTransaction($this->user),
            new CreateBudget($this->user),
        ];
    }

    /**
     * Automatic prompt caching: each call caches everything up to its last
     * message, so the next call in the same answer (after a tool result) and
     * the next message within five minutes re-read the instructions, history
     * and earlier tool results at a tenth of the price. Tool definitions have
     * their own breakpoint (#[CacheToolDefinitions]) as they never change.
     */
    public function providerOptions(Lab|string $provider): array
    {
        return in_array($provider, [Lab::Anthropic, 'anthropic'], true)
            ? ['cache_control' => ['type' => 'ephemeral']]
            : [];
    }

    /**
     * History sent with each message. Older turns rarely matter to a finance
     * question and each one is paid for again on every message.
     */
    protected function maxConversationMessages(): int
    {
        return 30;
    }

    public function middleware(): array
    {
        // A runaway turn (a huge pasted message, a long tool loop) stops instead of running up cost.
        return [
            Stop::unless(fn (PendingStep $step) => $step->usage->inputTokens < self::MAX_INPUT_TOKENS_PER_TURN),
        ];
    }
}
