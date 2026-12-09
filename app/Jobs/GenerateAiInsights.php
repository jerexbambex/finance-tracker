<?php

namespace App\Jobs;

use App\Ai\Agents\SpendingInsights;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerateAiInsights implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public User $user) {}

    /**
     * Cache key holding the latest AI insights result for a user.
     */
    public static function cacheKey(string $userId): string
    {
        return "ai_insights:{$userId}";
    }

    public function handle(): void
    {
        $summary = $this->prepareSpendingSummary();
        $text = $this->writeInsights($summary);

        Cache::put(self::cacheKey($this->user->id), [
            'status' => 'completed',
            'insights' => $text,
            'generated_at' => now()->toIso8601String(),
        ], now()->addDay());
    }

    public function failed(\Throwable $e): void
    {
        Log::error('GenerateAiInsights job failed: '.$e->getMessage());

        Cache::put(self::cacheKey($this->user->id), [
            'status' => 'failed',
            'insights' => 'AI insights temporarily unavailable. Please try again later.',
            'generated_at' => now()->toIso8601String(),
        ], now()->addHour());
    }

    private function prepareSpendingSummary(): array
    {
        $user = $this->user;

        return [
            'monthly_income' => $user->transactions()
                ->where('type', 'income')
                ->where('transaction_date', '>=', now()->startOfMonth())
                ->sum('amount') / 100,
            // Spending less refunds.
            'monthly_expenses' => max(0, $user->transactions()
                ->whereIn('type', Transaction::SPENDING_TYPES)
                ->where('transaction_date', '>=', now()->startOfMonth())
                ->sum(DB::raw(Transaction::sqlSpent('')))) / 100,
            'category_breakdown' => $user->transactions()
                ->selectRaw('category_id, SUM('.Transaction::sqlSpent('').') as total')
                ->with(['category' => fn ($query) => $query->where(fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->orWhereNull('user_id'))])
                ->whereIn('type', Transaction::SPENDING_TYPES)
                ->where('transaction_date', '>=', now()->startOfMonth())
                ->groupBy('category_id')
                ->get()
                ->filter(fn ($t) => $t->total > 0)
                ->values()
                ->map(fn ($t) => [
                    'category' => $t->category->name ?? 'Uncategorized',
                    'amount' => $t->total / 100,
                ]),
        ];
    }

    private function writeInsights(array $summary): string
    {
        $currency = $this->user->base_currency ?: 'USD';
        $money = fn (float $amount) => $currency.' '.number_format($amount, 2);

        $prompt = "This month so far:\n"
            .'Income: '.$money($summary['monthly_income'])."\n"
            .'Spending: '.$money($summary['monthly_expenses'])."\n\n"
            ."Spending by category:\n"
            .$summary['category_breakdown']->map(fn ($c) => "- {$c['category']}: ".$money($c['amount']))->join("\n");

        $text = (string) (new SpendingInsights($this->user))->prompt($prompt);

        return $text !== '' ? $text : 'Unable to generate AI insights at this time.';
    }
}
