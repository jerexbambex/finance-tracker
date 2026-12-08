<?php

namespace App\Http\Controllers\Api;

use App\Actions\Budgets\SaveBudget;
use App\Http\Requests\Api\Budgets\CopyBudgetsRequest;
use App\Http\Requests\Api\Budgets\SaveBudgetRequest;
use App\Http\Resources\Api\BudgetResource;
use App\Services\BudgetRollover;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BudgetController extends ApiController
{
    /**
     * Budgets for one month (that month's monthly budgets and the year's
     * yearly ones), this month by default. ?all=1 lists every period.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'year' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'all' => ['nullable', 'boolean'],
        ]);

        $year = (int) $request->input('year', now()->year);
        $month = (int) $request->input('month', now()->month);

        $budgets = $request->user()->budgets()
            ->with('category')
            ->unless($request->boolean('all'), fn ($query) => $query
                ->where('period_year', $year)
                ->where(fn ($query) => $query
                    ->where('period_type', 'yearly')
                    ->orWhere(fn ($query) => $query->where('period_type', 'monthly')->where('period_month', $month))))
            ->orderByDesc('period_year')
            ->orderByRaw('period_month IS NULL')
            ->orderByDesc('period_month')
            ->get();

        return response()->apiSuccess(BudgetResource::collection($budgets)->resolve($request));
    }

    public function store(SaveBudgetRequest $request, SaveBudget $saver): JsonResponse
    {
        $budget = $saver->handle($request->user(), $request->budgetData(), errorKey: 'categoryId');

        return response()->apiSuccess(BudgetResource::make($budget->load('category'))->resolve($request), status: 201);
    }

    public function show(Request $request, string $budget): JsonResponse
    {
        $budget = $request->user()->budgets()->with('category')->findOrFail($budget);

        return response()->apiSuccess(BudgetResource::make($budget)->resolve($request));
    }

    public function update(SaveBudgetRequest $request, string $budget, SaveBudget $saver): JsonResponse
    {
        $budget = $saver->handle($request->user(), $request->budgetData(), $request->user()->budgets()->findOrFail($budget), 'categoryId');

        return response()->apiSuccess(BudgetResource::make($budget->load('category'))->resolve($request));
    }

    public function destroy(Request $request, string $budget): JsonResponse
    {
        $request->user()->budgets()->findOrFail($budget)->delete();

        return response()->apiSuccess(message: 'Budget deleted.');
    }

    /** Copies one period's budgets into another; categories already budgeted there are skipped. */
    public function copy(CopyBudgetsRequest $request, BudgetRollover $rollover): JsonResponse
    {
        $created = $rollover->copy(
            $request->user(),
            (int) $request->validated('fromYear'),
            $request->validated('fromMonth'),
            (int) $request->validated('toYear'),
            $request->validated('toMonth'),
        );

        return response()->apiSuccess(['created' => $created]);
    }
}
