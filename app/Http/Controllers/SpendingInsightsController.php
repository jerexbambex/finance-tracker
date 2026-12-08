<?php

namespace App\Http\Controllers;

use App\Services\AiInsightsRequests;
use App\Services\SpendingInsights;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SpendingInsightsController extends Controller
{
    public function index(Request $request, SpendingInsights $insights)
    {
        $user = $request->user();

        return Inertia::render('insights/Index', [
            'insights' => $insights->for($user),
            'primaryCurrency' => $user->accounts()->where('is_active', true)->value('currency') ?? 'USD',
        ]);
    }

    public function generateAiInsights(Request $request, AiInsightsRequests $requests)
    {
        $result = $requests->start($request->user());

        return response()->json($result, $result['status'] === 'processing' ? 200 : 429);
    }

    public function aiInsightsStatus(Request $request, AiInsightsRequests $requests)
    {
        return response()->json($requests->status($request->user()));
    }
}
