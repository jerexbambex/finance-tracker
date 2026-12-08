<?php

namespace App\Http\Controllers\Api;

use App\Services\CashFlowProjection;
use App\Services\NetWorthSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Net worth history and the 90-day cash-flow projection. */
class ForecastController extends ApiController
{
    public function netWorth(Request $request, NetWorthSummary $summary): JsonResponse
    {
        $request->validate(['range' => ['nullable', 'integer', Rule::in(NetWorthSummary::RANGES)]]);

        return response()->apiSuccess($summary->for($request->user(), (int) $request->input('range', 90)));
    }

    public function cashFlow(Request $request, CashFlowProjection $projection): JsonResponse
    {
        return response()->apiSuccess($projection->for($request->user()));
    }
}
