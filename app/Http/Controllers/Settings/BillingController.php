<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\AiUsage;
use App\Services\Billing\PlanStripeSync;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

/**
 * Plans, usage and subscriptions. Paying, changing card and cancelling all
 * happen on Stripe's own pages (Checkout and the customer portal).
 */
class BillingController extends Controller
{
    public function index(Request $request, AiUsage $usage)
    {
        $user = $request->user();
        $currency = Plan::currencyFor($user);
        $current = $user->plan();
        $subscription = $user->subscription('default');

        return Inertia::render('settings/billing', [
            'currency' => strtoupper($currency),
            'plans' => Plan::where('is_active', true)->orderBy('sort_order')->get()->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'features' => $plan->displayFeatures(),
                'price_month' => $plan->price($currency, 'month'),
                'price_year' => $plan->price($currency, 'year'),
                'purchasable' => (bool) ($plan->stripePriceId($currency, 'month') || $plan->stripePriceId($currency, 'year')),
                'is_free' => $plan->isFree(),
                'is_current' => $plan->is($current) || ($current->exists === false && $plan->is_default),
            ]),
            'usage' => $usage->summary($user),
            'subscription' => $subscription?->valid() ? [
                'cancelled' => $subscription->canceled(),
                'ends_at' => $subscription->ends_at?->toDateString(),
            ] : null,
            'billingAvailable' => PlanStripeSync::configured(),
            'assignedPlan' => $user->assigned_plan_id !== null,
        ]);
    }

    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'string', Rule::exists('plans', 'id')->where('is_active', true)],
            'interval' => ['required', Rule::in(Plan::INTERVALS)],
        ]);
        $user = $request->user();

        // An admin-assigned plan overrides any subscription, so a purchase would change nothing.
        if ($user->assigned_plan_id !== null) {
            return back()->with('error', 'Your plan was set by Penniepal. Contact support to change it.');
        }

        $plan = Plan::findOrFail($validated['plan_id']);
        $priceId = $plan->stripePriceId(Plan::currencyFor($user), $validated['interval']);

        if (! PlanStripeSync::configured() || $priceId === null) {
            return back()->with('error', 'This plan can’t be bought yet. Please try again later.');
        }

        // Already subscribed: change plan in place, prorated by Stripe.
        if ($user->subscribed('default')) {
            try {
                $user->subscription('default')->swap($priceId);
            } catch (Throwable) {
                return back()->with('error', 'We couldn’t change your plan here. Use “Manage billing” to change it.');
            }

            return back()->with('success', "You’re now on the {$plan->name} plan.");
        }

        $checkout = $user->newSubscription('default', $priceId)->checkout([
            'success_url' => route('billing.index').'?checkout=success',
            'cancel_url' => route('billing.index'),
        ]);

        return Inertia::location($checkout->asStripeCheckoutSession()->url);
    }

    public function portal(Request $request)
    {
        return Inertia::location($request->user()->billingPortalUrl(route('billing.index')));
    }
}
