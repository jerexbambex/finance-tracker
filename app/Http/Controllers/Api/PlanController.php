<?php

namespace App\Http\Controllers\Api;

use App\Models\Plan;
use App\Services\AiUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The user's plan, what they've used of it this month, and the plans on
 * offer. Read-only: buying or changing a plan happens on the web (Stripe).
 */
class PlanController extends ApiController
{
    public function show(Request $request, AiUsage $usage): JsonResponse
    {
        $user = $request->user();
        $current = $user->plan();
        $currency = Plan::currencyFor($user);
        $summary = $usage->summary($user);
        $subscription = $user->subscription('default');

        return response()->apiSuccess([
            'plan' => [
                'id' => $current->exists ? $current->id : null,
                'name' => $current->name,
                'slug' => $current->slug,
                'isFree' => $current->isFree(),
                'assignedByAdmin' => $user->assigned_plan_id !== null,
            ],
            'usage' => [
                'statementReads' => ['used' => $summary['reads_used'], 'limit' => $summary['reads_limit']],
                'maxPagesPerStatement' => $summary['max_pages'],
                'chatMessages' => ['used' => $summary['chat_used'], 'limit' => $summary['chat_limit']],
                'receiptScans' => ['used' => $summary['receipts_used'], 'limit' => $summary['receipts_limit']],
                // A share of the month's AI allowance, never money: that's our cost, not the user's price.
                'aiAllowanceUsed' => $summary['ai_used_ratio'],
                'resetsOn' => $usage->meter($user)['resets_on'] ?? now($user->timezone ?: config('app.timezone'))->addMonthNoOverflow()->startOfMonth()->toDateString(),
            ],
            'subscription' => $subscription?->valid() ? [
                'cancelled' => $subscription->canceled(),
                'endsAt' => $subscription->ends_at?->toDateString(),
            ] : null,
            'currency' => strtoupper($currency),
            'plans' => Plan::where('is_active', true)->orderBy('sort_order')->get()->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'features' => $plan->displayFeatures(),
                'priceMonth' => $plan->price($currency, 'month') / 100,
                'priceYear' => $plan->price($currency, 'year') / 100,
                'isFree' => $plan->isFree(),
                'isCurrent' => $plan->is($current) || ($current->exists === false && $plan->is_default),
            ])->values(),
        ]);
    }
}
