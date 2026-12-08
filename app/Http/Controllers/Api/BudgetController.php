<?php

namespace App\Http\Controllers\Api;

use App\Actions\Budgets\SaveBudget;
use App\Http\Requests\Api\Budgets\CopyBudgetsRequest;
use App\Http\Requests\Api\Budgets\SaveBudgetRequest;
use App\Http\Resources\Api\BudgetResource;
use App\Services\BudgetRecommendations;
use App\Services\BudgetRollover;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

    /**
     * A suggested monthly budget for each category spent in over the last
     * three months but not budgeted this month: the average, plus 10%.
     */
    public function recommendations(Request $request, BudgetRecommendations $recommendations): JsonResponse
    {
        return response()->apiSuccess(CamelKeys::apply($recommendations->for($request->user())));
    }

    /** Creates this month's budget for a recommendation. */
    public function applyRecommendation(Request $request, BudgetRecommendations $recommendations): JsonResponse
    {
        $validated = $request->validate([
            'categoryId' => ['required', 'uuid', Rule::exists('categories', 'id')->where(fn ($query) => $query->where('user_id', $request->user()->id)->orWhereNull('user_id'))],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        $budget = $recommendations->apply($request->user(), $validated['categoryId'], (float) $validated['amount'], strtoupper($validated['currency']));
        $data = BudgetResource::make($budget->load('category'))->resolve($request);

        return $budget->wasRecentlyCreated
            ? response()->apiSuccess($data, status: 201)
            : response()->apiError('That category already has a budget this month.', 409, data: $data);
    }
}
