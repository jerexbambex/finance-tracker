<?php

namespace App\Http\Controllers\Api;

use App\Services\AiInsightsRequests;
use App\Services\SpendingInsights;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InsightsController extends ApiController
{
    /** Rule-based insights: unusual spending, trends, recurring expenses, patterns, savings ideas. */
    public function index(Request $request, SpendingInsights $insights): JsonResponse
    {
        $user = $request->user();

        return response()->apiSuccess([
            ...CamelKeys::apply($insights->for($user)),
            'primaryCurrency' => $user->accounts()->where('is_active', true)->value('currency') ?? 'USD',
        ]);
    }

    /**
     * Starts AI insights on the queue; poll GET /insights/ai for the result.
     * 429 when the daily cap or the plan's AI allowance is used up.
     */
    public function generateAi(Request $request, AiInsightsRequests $requests): JsonResponse
    {
        $result = CamelKeys::apply($requests->start($request->user()));

        if ($result['status'] !== 'processing') {
            return response()->apiError($result['message'], 429, data: $result)
                ->withHeaders(isset($result['retryAfter']) ? ['Retry-After' => $result['retryAfter']] : []);
        }

        return response()->apiSuccess($result, status: 202);
    }

    /** { status: idle|processing|completed|failed, insights, generatedAt } */
    public function aiStatus(Request $request, AiInsightsRequests $requests): JsonResponse
    {
        return response()->apiSuccess(CamelKeys::apply($requests->status($request->user())));
    }
}
