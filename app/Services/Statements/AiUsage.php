<?php

namespace App\Services\Statements;

use App\Models\ChatTurn;
use App\Models\Plan;
use App\Models\StatementRead;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * What PDF statement reads cost, and whether a user may start another.
 *
 * Three limits, all per calendar month:
 * - reads: the number of statements the user's plan includes;
 * - pages per statement, so merging every statement into one PDF doesn't
 *   turn one read into ten;
 * - spend: what the plan's reads may cost in total, and what the whole app
 *   may spend, measured in actual tokens. This is the backstop that holds
 *   however a file is put together.
 *
 * A read is reserved in the ledger (StatementRead, pending, estimated cost)
 * before it starts, so reads started side by side all count.
 */
class AiUsage
{
    /**
     * Before a read, output is estimated at this share of the input tokens.
     * Output grows with the number of transactions (plus Claude's reasoning),
     * not the pages: a 4-page, 25-transaction statement is about 8k in, 3k out.
     */
    private const OUTPUT_ESTIMATE_RATIO = 0.35;

    /** Input tokens per page when the exact count isn't available. */
    public const TOKENS_PER_PAGE_ESTIMATE = 2500;

    /** When neither pages nor tokens are known, assume the longest statement the plan allows (or this many pages). */
    private const UNKNOWN_SIZE_PAGES = 20;

    private const MICROS_PER_CENT = 10000;

    /**
     * Checks every limit and reserves the read, atomically per user.
     *
     * @throws UnreadableStatement with a reason the page can offer an upgrade for
     */
    public function reserve(User $user, ?int $pages, ?int $countedTokens): StatementRead
    {
        return Cache::lock("statement-reads:{$user->id}", 10)->block(5, function () use ($user, $pages, $countedTokens) {
            $plan = $user->plan();
            $model = (string) config('services.anthropic.statement_model');
            $inputTokens = $countedTokens
                ?? ($pages ?? $plan->max_pages_per_statement ?? self::UNKNOWN_SIZE_PAGES) * self::TOKENS_PER_PAGE_ESTIMATE;
            $outputTokens = (int) ceil($inputTokens * self::OUTPUT_ESTIMATE_RATIO);
            $estimate = $this->costMicros($model, $inputTokens, $outputTokens);

            $this->authorize($user, $plan, $pages, $estimate);

            return StatementRead::create([
                'user_id' => $user->id,
                'status' => StatementRead::PENDING,
                'model' => $model,
                'pages' => $pages,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'cost_micros' => $estimate,
            ]);
        });
    }

    /** The read finished: replace the estimate with what it actually used. */
    public function settle(StatementRead $read, string $model, int $inputTokens, int $outputTokens): void
    {
        $read->update([
            'status' => StatementRead::DONE,
            'model' => $model,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cost_micros' => $this->costMicros($model, $inputTokens, $outputTokens),
        ]);
    }

    /** Claude was paid but returned nothing usable: counts toward spend, not reads. */
    public function charge(StatementRead $read): void
    {
        $read->update(['status' => StatementRead::FAILED]);
    }

    /** The read never reached Claude: it costs nothing and counts for nothing. */
    public function release(StatementRead $read): void
    {
        $read->delete();
    }

    /** Input tokens one assistant message is assumed to use before it runs. */
    private const CHAT_ESTIMATE_INPUT_TOKENS = 20000;

    private const CHAT_ESTIMATE_OUTPUT_TOKENS = 1000;

    /**
     * Why the user can't send the assistant another message, or null if they can.
     * Counted per message; tokens are added by recordChatStep as it's answered.
     */
    public function chatRefusal(User $user): ?string
    {
        $plan = $user->plan();
        $upgrade = $plan->isFree() ? ' Upgrade for more, or come back next month.' : ' It resets next month.';

        if ($plan->chat_messages_per_month !== null && $this->chatMessagesThisMonth($user) >= $plan->chat_messages_per_month) {
            return "You’ve used the {$plan->chat_messages_per_month} assistant messages in your {$plan->name} plan this month.{$upgrade}";
        }

        $estimate = $this->costMicros((string) config('services.anthropic.chat_model'), self::CHAT_ESTIMATE_INPUT_TOKENS, self::CHAT_ESTIMATE_OUTPUT_TOKENS);

        if ($plan->monthly_ai_budget_cents !== null
            && $this->spentThisMonth($user) + $estimate > $plan->monthly_ai_budget_cents * self::MICROS_PER_CENT) {
            return "You’ve reached this month’s AI allowance on the {$plan->name} plan.{$upgrade}";
        }

        $appBudget = config('services.anthropic.monthly_budget_usd');
        if (is_numeric($appBudget) && $this->appSpentThisMonth() + $estimate > (float) $appBudget * 1_000_000) {
            return 'The assistant is paused until next month. Everything else in Penniepal still works.';
        }

        return null;
    }

    public function startChatTurn(User $user): ChatTurn
    {
        return ChatTurn::create(['user_id' => $user->id]);
    }

    /** Adds one model call's usage to the user's latest message. */
    public function recordChatStep(User $user, string $model, int $inputTokens, int $outputTokens): void
    {
        $turn = ChatTurn::where('user_id', $user->id)->where('created_at', '>=', now()->subHour())->latest()->first()
            ?? $this->startChatTurn($user);

        $turn->model = $model;
        $turn->input_tokens += $inputTokens;
        $turn->output_tokens += $outputTokens;
        $turn->cost_micros += $this->costMicros($model, $inputTokens, $outputTokens);
        $turn->save();
    }

    public function chatMessagesThisMonth(User $user): int
    {
        return ChatTurn::where('user_id', $user->id)->where('created_at', '>=', $this->monthStart($user))->count();
    }

    /**
     * @return array{plan: string, reads_used: int, reads_limit: ?int, max_pages: ?int, chat_used: int, chat_limit: ?int, spend_left_ratio: ?float}
     */
    public function summary(User $user): array
    {
        $plan = $user->plan();
        $budget = $plan->monthly_ai_budget_cents;

        return [
            'plan' => $plan->name,
            'reads_used' => $this->readsThisMonth($user),
            'reads_limit' => $plan->pdf_reads_per_month,
            'max_pages' => $plan->max_pages_per_statement,
            'chat_used' => $this->chatMessagesThisMonth($user),
            'chat_limit' => $plan->chat_messages_per_month,
            'spend_left_ratio' => $budget ? max(0, 1 - $this->spentThisMonth($user) / ($budget * self::MICROS_PER_CENT)) : null,
        ];
    }

    public function readsThisMonth(User $user): int
    {
        return StatementRead::where('user_id', $user->id)
            ->whereIn('status', [StatementRead::PENDING, StatementRead::DONE])
            ->where('created_at', '>=', $this->monthStart($user))
            ->count();
    }

    /** Statement reads and assistant messages together. */
    public function spentThisMonth(User $user): int
    {
        $since = $this->monthStart($user);

        return (int) StatementRead::where('user_id', $user->id)->where('created_at', '>=', $since)->sum('cost_micros')
            + (int) ChatTurn::where('user_id', $user->id)->where('created_at', '>=', $since)->sum('cost_micros');
    }

    public function appSpentThisMonth(): int
    {
        $since = now()->startOfMonth();

        return (int) StatementRead::where('created_at', '>=', $since)->sum('cost_micros')
            + (int) ChatTurn::where('created_at', '>=', $since)->sum('cost_micros');
    }

    /** Millionths of a US dollar. */
    public function costMicros(string $model, int $inputTokens, int $outputTokens): int
    {
        $prices = config('services.anthropic.prices', []);
        $bare = preg_replace('/^anthropic\./', '', $model);
        // Unknown model (a new fallback, say): cost it at the dearest known rate.
        [$in, $out] = $prices[$bare] ?? collect($prices)->sortByDesc(fn ($p) => $p[1])->first() ?? [0, 0];

        return (int) ceil($inputTokens * $in + $outputTokens * $out);
    }

    /**
     * @throws UnreadableStatement
     */
    private function authorize(User $user, Plan $plan, ?int $pages, int $estimate): void
    {
        $upgrade = $plan->isFree() ? ' Upgrade for more, or' : ' You can';

        if ($plan->max_pages_per_statement !== null && $pages !== null && $pages > $plan->max_pages_per_statement) {
            throw new UnreadableStatement(
                "This statement has {$pages} pages. The {$plan->name} plan reads statements of up to {$plan->max_pages_per_statement} pages: download a shorter period, or upgrade.",
                'plan_pages',
            );
        }

        if ($plan->pdf_reads_per_month !== null && $this->readsThisMonth($user) >= $plan->pdf_reads_per_month) {
            throw new UnreadableStatement(
                "You’ve used the {$plan->pdf_reads_per_month} PDF statements in your {$plan->name} plan this month.{$upgrade} upload a CSV or Excel export, which is always unlimited.",
                'plan_reads',
            );
        }

        if ($plan->monthly_ai_budget_cents !== null
            && $this->spentThisMonth($user) + $estimate > $plan->monthly_ai_budget_cents * self::MICROS_PER_CENT) {
            throw new UnreadableStatement(
                "This statement is bigger than what’s left of your {$plan->name} plan’s PDF reading this month.{$upgrade} upload a shorter statement, or a CSV or Excel export.",
                'plan_budget',
            );
        }

        $appBudget = config('services.anthropic.monthly_budget_usd');
        if (is_numeric($appBudget) && $this->appSpentThisMonth() + $estimate > (float) $appBudget * 1_000_000) {
            throw new UnreadableStatement(
                'Reading PDF statements is paused until next month. CSV and Excel uploads still work.',
                'paused',
            );
        }
    }

    /** Months follow the user's own calendar. */
    private function monthStart(User $user): Carbon
    {
        return now($user->timezone ?: config('app.timezone'))->startOfMonth()->setTimezone(config('app.timezone'));
    }
}
