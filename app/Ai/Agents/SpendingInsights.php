<?php

namespace App\Ai\Agents;

use App\Ai\Contracts\MetersUsage;
use App\Models\AiUsageRecord;
use App\Models\User;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

/**
 * Writes a few personal insights from a month's spending totals, for the
 * Insights page. Gets totals only, never transactions; one call per request,
 * metered against the user's monthly AI allowance.
 */
#[MaxTokens(1000)]
#[Timeout(50)]
class SpendingInsights implements Agent, MetersUsage
{
    use Promptable;

    public function __construct(public ?User $user = null) {}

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
        return 'You are a personal finance coach. From a summary of this month’s income and spending, give 3 to 5 specific, practical insights and suggestions in a friendly tone. '
            .'Refer to the actual categories and amounts, keep each point to one or two sentences, and use a short bulleted list. '
            .'Give general budgeting advice only: don’t recommend specific investments or financial products.';
    }

    public function usageOwner(): ?User
    {
        return $this->user;
    }

    public function usageFeature(): string
    {
        return AiUsageRecord::INSIGHTS;
    }
}
