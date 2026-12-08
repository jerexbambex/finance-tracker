<?php

use App\Jobs\GenerateAiInsights;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Queue::fake();
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

test('lists the rule-based insights', function () {
    $this->getJson('/api/v1/insights')
        ->assertOk()
        ->assertJsonStructure(['data' => ['unusualSpending', 'categoryTrends', 'recurringExpenses', 'spendingPatterns', 'savingsOpportunities', 'primaryCurrency']]);
});

test('AI insights start on the queue and report progress', function () {
    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => null]);

    $this->getJson('/api/v1/insights/ai')->assertOk()->assertJsonPath('data.status', 'idle');

    $this->postJson('/api/v1/insights/ai')->assertAccepted()->assertJsonPath('data.status', 'processing');
    Queue::assertPushed(GenerateAiInsights::class);

    $this->getJson('/api/v1/insights/ai')->assertOk()->assertJsonPath('data.status', 'processing');
});

test('AI insights stop at the daily cap', function () {
    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => null]);
    foreach (range(1, 5) as $i) {
        RateLimiter::increment('ai-insights:'.$this->user->id, decaySeconds: 86400);
    }

    $this->postJson('/api/v1/insights/ai')
        ->assertTooManyRequests()
        ->assertJsonPath('success', false)
        ->assertJsonPath('data.status', 'rate_limited')
        ->assertHeader('Retry-After');
});

test('AI insights are refused when the plan has no AI allowance', function () {
    Plan::where('slug', 'free')->update(['monthly_ai_budget_cents' => 0]);

    $this->postJson('/api/v1/insights/ai')
        ->assertTooManyRequests()
        ->assertJsonPath('data.status', 'limit_reached');

    Queue::assertNothingPushed();
});
