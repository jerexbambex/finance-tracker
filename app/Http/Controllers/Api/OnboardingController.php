<?php

namespace App\Http\Controllers\Api;

use App\Services\OnboardingChecklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The getting-started checklist shown on the dashboard. */
class OnboardingController extends ApiController
{
    public function show(Request $request, OnboardingChecklist $checklist): JsonResponse
    {
        return response()->apiSuccess($checklist->for($request->user()));
    }

    /** Hides the checklist for good. */
    public function dismiss(Request $request, OnboardingChecklist $checklist): JsonResponse
    {
        $user = $request->user();
        $user->forceFill(['onboarding' => [...($user->onboarding ?? []), 'dismissed_at' => now()->toIso8601String()]])->save();

        return response()->apiSuccess($checklist->for($user->fresh()));
    }
}
