<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\Onboarding\SaveOnboardingAnswersRequest;
use App\Models\OnboardingAnswers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Margin app's first-run questions: what the user answered, or that
 * they skipped them, so another device doesn't ask again. API only: the
 * website's own onboarding is the dashboard's getting-started checklist.
 */
class OnboardingAnswersController extends ApiController
{
    public function show(Request $request): JsonResponse
    {
        return response()->apiSuccess($this->present($request->user()->onboardingAnswers));
    }

    /** Replaces the saved answers; a field left out is cleared. */
    public function update(SaveOnboardingAnswersRequest $request): JsonResponse
    {
        $answers = $request->user()->onboardingAnswers()->updateOrCreate(
            [],
            [...$request->answers(), 'answered_at' => now()],
        );

        // Their first word on what they earn; after that it's changed with PUT /income.
        if ($request->user()->declared_income === null && $answers->monthly_income > 0) {
            $request->user()->declareIncome($answers->monthly_income, $answers->currency);
        }

        return response()->apiSuccess($this->present($answers));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(?OnboardingAnswers $answers): array
    {
        return [
            'status' => $answers?->status ?? 'notStarted',
            'answeredAt' => $answers?->answered_at?->toIso8601String(),
            'currency' => $answers?->currency,
            'monthlyIncome' => $answers?->monthly_income,
            'topExpense' => $answers?->top_expense,
            'goal' => $answers?->goal,
            'goalAmount' => $answers?->goal_amount,
            'notifications' => $answers?->notifications,
        ];
    }
}
