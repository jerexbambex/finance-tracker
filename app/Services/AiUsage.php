<?php

namespace App\Services;

use App\Models\AiUsageRecord;
use App\Models\ChatTurn;
use App\Models\Plan;
use App\Models\StatementRead;
use App\Models\User;
use App\Services\Statements\UnreadableStatement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Every AI feature's token usage and cost, and the plan limits on it.
 *
 * Each model call is recorded in AiUsageRecord (feature, model, tokens,
 * cost). Per calendar month, in the user's timezone:
 * - each plan's monthly AI allowance (Plan::monthly_ai_budget_cents) caps
 *   what one user's PDF reads, assistant messages and insights cost together;
 * - an app-wide ceiling (STATEMENT_AI_MONTHLY_BUDGET_USD) caps everyone;
 * - feature counts sit on top: PDF statements (and pages per statement),
 *   assistant messages and receipt scans per plan.
 *
 * A PDF read is reserved (StatementRead, pending, estimated cost) before it
 * starts, so reads started side by side all count; its estimate counts
 * toward spend until the actual usage is recorded.
 */
class AiUsage
{
    /**
     * Before a read, output is estimated at this share of the input tokens.
     * Output grows with the number of transactions, not the pages: a 4-page,
     * 25-transaction statement is about 9k in, 3k out.
     */
    private const OUTPUT_ESTIMATE_RATIO = 0.35;

    /** Input tokens per page when the exact count isn't available. */
    public const TOKENS_PER_PAGE_ESTIMATE = 2500;

    /** When neither pages nor tokens are known, assume the longest statement the plan allows (or this many pages). */
    private const UNKNOWN_SIZE_PAGES = 20;

    /** What one assistant message or insights request is assumed to use before it runs. */
    private const CHAT_ESTIMATE = [20000, 1000];

    private const INSIGHTS_ESTIMATE = [2000, 1000];

    /** One receipt photo (at most 1568px on its long side) and the draft read from it. */
    private const RECEIPT_ESTIMATE = [3000, 1000];

    /** Prompt cache pricing relative to normal input (Anthropic: reads 0.1×, 5-minute writes 1.25×). */
    private const CACHE_READ_RATE = 0.1;

    private const CACHE_WRITE_RATE = 1.25;

    private const MICROS_PER_CENT = 10000;

    // ── Recording ────────────────────────────────────────────────────────────

    /** Records one model call. $inputTokens is the total, cache reads and writes included. */
    public function record(User|string $user, string $feature, string $model, int $inputTokens, int $outputTokens, int $cacheReadTokens = 0, int $cacheWriteTokens = 0): AiUsageRecord
    {
        return AiUsageRecord::create([
            'user_id' => $user instanceof User ? $user->id : $user,
            'feature' => $feature,
            'model' => $model,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cache_read_tokens' => $cacheReadTokens,
            'cache_write_tokens' => $cacheWriteTokens,
            'cost_micros' => $this->costMicros($model, $inputTokens, $outputTokens, $cacheReadTokens, $cacheWriteTokens),
        ]);
    }

    /**
     * Millionths of a US dollar. $inputTokens is the total, including any
     * tokens read from or written to the prompt cache, which are priced at
     * their own rates so users are charged what we actually pay. For one
     * request: adding several up first can cross a long-prompt price none did.
     */
    public function costMicros(string $model, int $inputTokens, int $outputTokens, int $cacheReadTokens = 0, int $cacheWriteTokens = 0): int
    {
        $prices = config('services.anthropic.prices', []);
        $bare = preg_replace('/^anthropic\./', '', $model);
        // Unknown model (a new fallback, say): cost it at the dearest known rate.
        [$in, $out] = $prices[$bare] ?? collect($prices)->sortByDesc(fn ($p) => $p[1])->first() ?? [0, 0];

        // Over the model's prompt size, every token of the request costs more.
        $long = config('services.anthropic.long_prompt_prices', [])[$bare] ?? null;
        if ($long !== null && $inputTokens > $long[0]) {
            [, $in, $out] = $long;
        }

        $uncached = max(0, $inputTokens - $cacheReadTokens - $cacheWriteTokens);

        return (int) ceil(($uncached + $cacheReadTokens * self::CACHE_READ_RATE + $cacheWriteTokens * self::CACHE_WRITE_RATE) * $in + $outputTokens * $out);
    }

    // ── PDF statements ───────────────────────────────────────────────────────

    /**
     * Checks every limit and reserves the read, atomically per user. $parts
     * is how many requests it will be read in (PdfSplitter), each priced alone.
     *
     * @throws UnreadableStatement with a reason the page can offer an upgrade for
     */
    public function reserve(User $user, ?int $pages, ?int $countedTokens, int $parts = 1): StatementRead
    {
        return Cache::lock("statement-reads:{$user->id}", 10)->block(5, function () use ($user, $pages, $countedTokens, $parts) {
            $plan = $user->plan();
            $model = (string) config('services.anthropic.statement_model');
            $inputTokens = $countedTokens
                ?? ($pages ?? $plan->max_pages_per_statement ?? self::UNKNOWN_SIZE_PAGES) * self::TOKENS_PER_PAGE_ESTIMATE;
            $outputTokens = (int) ceil($inputTokens * self::OUTPUT_ESTIMATE_RATIO);
            $estimate = $parts * $this->costMicros($model, (int) ceil($inputTokens / $parts), (int) ceil($outputTokens / $parts));

            $this->authorizeRead($user, $plan, $pages, $estimate);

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

    /**
     * The read finished: record each model call it made (one per part, and a
     * fallback re-read) and replace the reservation's estimate with the totals.
     *
     * @param  list<array{model: string, input_tokens: int, output_tokens: int}>  $calls
     */
    public function settle(StatementRead $read, array $calls): void
    {
        $this->close($read, StatementRead::DONE, $calls);
    }

    /**
     * Claude was paid but returned nothing usable: counts toward spend, not
     * reads. At the estimate when the calls made aren't known.
     *
     * @param  list<array{model: string, input_tokens: int, output_tokens: int}>  $calls
     */
    public function charge(StatementRead $read, array $calls = []): void
    {
        $this->close($read, StatementRead::FAILED, $calls ?: [$read->only(['model', 'input_tokens', 'output_tokens'])]);
    }

    /** @param  list<array{model: string, input_tokens: int, output_tokens: int}>  $calls */
    private function close(StatementRead $read, string $status, array $calls): void
    {
        $records = array_map(fn (array $call) => $this->record($read->user_id, AiUsageRecord::STATEMENT, $call['model'], $call['input_tokens'], $call['output_tokens']), $calls);

        $read->update([
            'status' => $status,
            'model' => end($calls)['model'] ?? $read->model,
            'input_tokens' => array_sum(array_column($calls, 'input_tokens')),
            'output_tokens' => array_sum(array_column($calls, 'output_tokens')),
            'cost_micros' => array_sum(array_map(fn ($r) => $r->cost_micros, $records)),
        ]);
        Cache::forget(self::callsKey($read));
    }

    /** The read never reached Claude: it costs nothing and counts for nothing. */
    public function release(StatementRead $read): void
    {
        $read->delete();
    }

    /**
     * Notes a model call of a running read as soon as it's answered. The job
     * can be stopped at any moment (its time limit, a deploy), and then this
     * is all that's known of what was paid for: see abandon().
     *
     * @param  array{model: string, input_tokens: int, output_tokens: int}  $call
     */
    public function noteCall(StatementRead $read, array $call): void
    {
        Cache::put(self::callsKey($read), [...Cache::get(self::callsKey($read), []), $call], now()->addDay());
    }

    /**
     * The job stopped without settling the read: charges the calls it had
     * noted, or gives the read back if there were none. A call cut off before
     * its answer was complete isn't charged, as its cost isn't known.
     */
    public function abandon(StatementRead $read): void
    {
        $calls = $read->status === StatementRead::PENDING ? Cache::get(self::callsKey($read), []) : [];

        $calls === [] ? $this->release($read) : $this->charge($read, $calls);
    }

    private static function callsKey(StatementRead $read): string
    {
        return "statement-read-calls:{$read->id}";
    }

    public function readsThisMonth(User $user): int
    {
        return StatementRead::where('user_id', $user->id)
            ->whereIn('status', [StatementRead::PENDING, StatementRead::DONE])
            ->where('created_at', '>=', $this->monthStart($user))
            ->count();
    }

    // ── Assistant and insights ───────────────────────────────────────────────

    /** Why the user can't send the assistant another message, or null if they can. */
    public function chatRefusal(User $user): ?string
    {
        $plan = $user->plan();

        if ($plan->chat_messages_per_month !== null && $this->chatMessagesThisMonth($user) >= $plan->chat_messages_per_month) {
            return "You’ve used the {$plan->chat_messages_per_month} assistant messages in your {$plan->name} plan this month.".$this->upgradeHint($plan);
        }

        return $this->approvalRefusal($user);
    }

    /**
     * Why the assistant can't carry on once the user approves or rejects a
     * change, or null if it can. That finishes a message already counted, so
     * only the AI allowance applies, not the plan's number of messages.
     */
    public function approvalRefusal(User $user): ?string
    {
        return $this->allowanceRefusal($user, $this->costMicros((string) config('services.anthropic.chat_model'), ...self::CHAT_ESTIMATE), 'The assistant');
    }

    /** Why the user can't generate AI spending insights now, or null if they can. */
    public function insightsRefusal(User $user): ?string
    {
        return $this->allowanceRefusal($user, $this->costMicros((string) config('services.anthropic.chat_model'), ...self::INSIGHTS_ESTIMATE), 'AI insights are');
    }

    /**
     * Checks every limit and counts the message, atomically per user, so
     * messages sent at once from several devices can't pass the limit together.
     *
     * @return ChatTurn|string the counted message, or why it can't be sent
     */
    public function startChatTurn(User $user): ChatTurn|string
    {
        return Cache::lock("chat-turns:{$user->id}", 10)->block(5, fn () => $this->chatRefusal($user) ?? ChatTurn::create(['user_id' => $user->id]));
    }

    /** The message this run was answering failed: it no longer counts toward the plan's messages. */
    public function refundChatTurn(string $runId): void
    {
        ChatTurn::where('run_id', $runId)->delete();
    }

    public function chatMessagesThisMonth(User $user): int
    {
        return ChatTurn::where('user_id', $user->id)->where('created_at', '>=', $this->monthStart($user))->count();
    }

    // ── Receipt scans ────────────────────────────────────────────────────────

    /**
     * Why the user can't scan another receipt, or null if they can.
     *
     * @return array{message: string, reason: string}|null reason: plan_receipts, plan_budget or paused
     */
    public function receiptRefusal(User $user): ?array
    {
        $plan = $user->plan();

        if ($plan->receipt_scans_per_month !== null && $this->receiptScansThisMonth($user) >= $plan->receipt_scans_per_month) {
            return [
                'message' => "You’ve used the {$plan->receipt_scans_per_month} receipt scans in your {$plan->name} plan this month.".$this->upgradeHint($plan).' You can still add the transaction by hand.',
                'reason' => 'plan_receipts',
            ];
        }

        return $this->allowanceBlock($user, $this->costMicros((string) config('services.anthropic.receipt_model'), ...self::RECEIPT_ESTIMATE), 'Receipt scanning is');
    }

    /** Every scan Claude was paid for counts, whether or not it found a receipt. */
    public function receiptScansThisMonth(User $user): int
    {
        return AiUsageRecord::where('user_id', $user->id)
            ->where('feature', AiUsageRecord::RECEIPT)
            ->where('created_at', '>=', $this->monthStart($user))
            ->count();
    }

    // ── Totals ───────────────────────────────────────────────────────────────

    /** Every AI feature together, plus PDF reads still running (at their estimate). */
    public function spentThisMonth(User $user): int
    {
        $since = $this->monthStart($user);

        return (int) AiUsageRecord::where('user_id', $user->id)->where('created_at', '>=', $since)->sum('cost_micros')
            + (int) StatementRead::where('user_id', $user->id)->where('status', StatementRead::PENDING)->where('created_at', '>=', $since)->sum('cost_micros');
    }

    public function appSpentThisMonth(): int
    {
        $since = now()->startOfMonth();

        return (int) AiUsageRecord::where('created_at', '>=', $since)->sum('cost_micros')
            + (int) StatementRead::where('status', StatementRead::PENDING)->where('created_at', '>=', $since)->sum('cost_micros');
    }

    /**
     * @return array<string, array{label: string, calls: int, input_tokens: int, output_tokens: int}>
     */
    public function tokensThisMonth(User $user): array
    {
        $rows = AiUsageRecord::where('user_id', $user->id)
            ->where('created_at', '>=', $this->monthStart($user))
            ->selectRaw('feature, count(*) as calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens')
            ->groupBy('feature')
            ->get()
            ->keyBy('feature');

        $usage = [];
        foreach (AiUsageRecord::FEATURES as $feature => $label) {
            $row = $rows->get($feature);
            $usage[$feature] = [
                'label' => $label,
                'calls' => (int) ($row->calls ?? 0),
                'input_tokens' => (int) ($row->input_tokens ?? 0),
                'output_tokens' => (int) ($row->output_tokens ?? 0),
            ];
        }

        return $usage;
    }

    /**
     * @return array{plan: string, reads_used: int, reads_limit: ?int, max_pages: ?int, chat_used: int, chat_limit: ?int, receipts_used: int, receipts_limit: ?int, ai_used_ratio: ?float, spend_left_ratio: ?float, tokens: array<string, array{label: string, calls: int, input_tokens: int, output_tokens: int}>}
     */
    public function summary(User $user): array
    {
        $plan = $user->plan();
        $budget = $plan->monthly_ai_budget_cents;
        $used = $budget ? min(1, $this->spentThisMonth($user) / ($budget * self::MICROS_PER_CENT)) : null;

        return [
            'plan' => $plan->name,
            'reads_used' => $this->readsThisMonth($user),
            'reads_limit' => $plan->pdf_reads_per_month,
            'max_pages' => $plan->max_pages_per_statement,
            'chat_used' => $this->chatMessagesThisMonth($user),
            'chat_limit' => $plan->chat_messages_per_month,
            'receipts_used' => $this->receiptScansThisMonth($user),
            'receipts_limit' => $plan->receipt_scans_per_month,
            'ai_used_ratio' => $budget === 0 ? 1.0 : $used,
            'spend_left_ratio' => $used === null ? null : 1 - $used,
            'tokens' => $this->tokensThisMonth($user),
        ];
    }

    /**
     * The sidebar's allowance card: how much of the month's AI allowance is
     * used, as a share (never in dollars: that's our cost, not the user's
     * price), and when it resets. Null when the plan has no allowance cap.
     *
     * @return array{plan: string, free: bool, used_ratio: float, resets_on: string}|null
     */
    public function meter(User $user): ?array
    {
        $plan = $user->plan();
        $budget = $plan->monthly_ai_budget_cents;

        if ($budget === null) {
            return null;
        }

        $timezone = $user->timezone ?: config('app.timezone');

        return [
            'plan' => $plan->name,
            'free' => $plan->isFree(),
            'used_ratio' => $budget === 0 ? 1.0 : round(min(1, $this->spentThisMonth($user) / ($budget * self::MICROS_PER_CENT)), 4),
            'resets_on' => now($timezone)->addMonthNoOverflow()->startOfMonth()->toDateString(),
        ];
    }

    // ── Limits ───────────────────────────────────────────────────────────────

    /** The plan's monthly AI allowance and the app-wide ceiling, for a call estimated at $estimate. */
    private function allowanceRefusal(User $user, int $estimate, string $feature): ?string
    {
        return $this->allowanceBlock($user, $estimate, $feature)['message'] ?? null;
    }

    /**
     * @return array{message: string, reason: string}|null reason: plan_budget or paused
     */
    private function allowanceBlock(User $user, int $estimate, string $feature): ?array
    {
        $plan = $user->plan();

        if ($plan->monthly_ai_budget_cents !== null
            && $this->spentThisMonth($user) + $estimate > $plan->monthly_ai_budget_cents * self::MICROS_PER_CENT) {
            return ['message' => "You’ve reached this month’s AI allowance on the {$plan->name} plan.".$this->upgradeHint($plan), 'reason' => 'plan_budget'];
        }

        $appBudget = config('services.anthropic.monthly_budget_usd');
        if (is_numeric($appBudget) && $this->appSpentThisMonth() + $estimate > (float) $appBudget * 1_000_000) {
            return ['message' => "{$feature} paused until next month. Everything else in Penniepal still works.", 'reason' => 'paused'];
        }

        return null;
    }

    private function upgradeHint(Plan $plan): string
    {
        return $plan->isFree() ? ' Upgrade for more, or come back next month.' : ' It resets next month.';
    }

    /**
     * @throws UnreadableStatement
     */
    private function authorizeRead(User $user, Plan $plan, ?int $pages, int $estimate): void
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
                "This statement is bigger than what’s left of your {$plan->name} plan’s AI allowance this month.{$upgrade} upload a shorter statement, or a CSV or Excel export.",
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
