<?php

namespace App\Services;

use App\Jobs\GenerateAiInsights;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Starts an AI insights run on the queue, within the user's daily cap
 * (5 a day) and the plan's monthly AI allowance, and reports its progress.
 */
class AiInsightsRequests
{
    public const DAILY_LIMIT = 5;

    public function __construct(private AiUsage $usage) {}

    /**
     * @return array{status: 'processing'|'rate_limited'|'limit_reached', message?: string, retry_after?: int}
     */
    public function start(User $user): array
    {
        $key = 'ai-insights:'.$user->id;

        // Per-user daily cap (counter decays after 24h) to bound AI cost.
        if (RateLimiter::tooManyAttempts($key, maxAttempts: self::DAILY_LIMIT)) {
            return [
                'status' => 'rate_limited',
                'message' => 'Daily AI insight limit reached. Try again tomorrow.',
                'retry_after' => RateLimiter::availableIn($key),
            ];
        }

        // Insights share the plan's monthly AI allowance with statements and the assistant.
        if ($refusal = $this->usage->insightsRefusal($user)) {
            return ['status' => 'limit_reached', 'message' => $refusal];
        }

        RateLimiter::increment($key, decaySeconds: 86400);

        Cache::put(GenerateAiInsights::cacheKey($user->id), [
            'status' => 'processing',
            'insights' => null,
            'generated_at' => now()->toIso8601String(),
        ], now()->addDay());

        GenerateAiInsights::dispatch($user);

        return ['status' => 'processing'];
    }

    /**
     * @return array<string, mixed>
     */
    public function status(User $user): array
    {
        return Cache::get(GenerateAiInsights::cacheKey($user->id)) ?? ['status' => 'idle', 'insights' => null];
    }
}
