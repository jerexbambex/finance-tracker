<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\AccountResource;
use App\Http\Resources\Api\TransactionResource;
use App\Models\Reminder;
use App\Services\DashboardSummary;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The same figures as the web dashboard. Money maps are keyed by currency
 * code ({ "NGN": 1200.5 }) because amounts in different currencies are
 * never added together.
 */
class DashboardController extends ApiController
{
    public function __invoke(Request $request, DashboardSummary $summary): JsonResponse
    {
        $request->validate(['range' => ['nullable', Rule::in(DashboardSummary::RANGES)]]);

        $data = $summary->for($request->user(), $request->query('range'));

        return response()->apiSuccess([
            'range' => $data['range'],
            'accounts' => AccountResource::collection($data['accounts'])->resolve($request),
            'balancesByCurrency' => $data['balancesByCurrency'],
            'netWorth' => $data['netWorth'],
            'safeToSpend' => CamelKeys::apply($data['safeToSpend']),
            'incomeBasis' => CamelKeys::apply($data['incomeBasis']),
            'onboarding' => CamelKeys::apply($data['onboarding']),
            'income' => ['current' => $data['incomeByCurrency'], 'previous' => $data['previousIncomeByCurrency']],
            'expenses' => ['current' => $data['expensesByCurrency'], 'previous' => $data['previousExpensesByCurrency']],
            'categorySpending' => $data['categorySpending'],
            'monthlyTrend' => $data['monthlyTrend'],
            'budgets' => CamelKeys::apply($data['budgets']),
            'goals' => CamelKeys::apply($data['goals']),
            'subscriptions' => CamelKeys::apply($data['subscriptions']),
            'subscriptionsMonthly' => $data['subscriptionsMonthly'],
            'recentTransactions' => TransactionResource::collection($data['recentTransactions'])->resolve($request),
            'upcomingReminders' => $data['upcomingReminders']->map(fn (Reminder $reminder) => [
                'id' => $reminder->id,
                'title' => $reminder->title,
                'amount' => $reminder->amount === null ? null : (float) $reminder->amount,
                'dueDate' => $reminder->due_date?->toDateString(),
                'isRecurring' => (bool) $reminder->is_recurring,
                'category' => $reminder->category ? ['name' => $reminder->category->name, 'color' => $reminder->category->color] : null,
            ])->values(),
        ]);
    }
}
