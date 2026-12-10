<?php

namespace App\Http\Controllers\Api;

use App\Actions\Goals\AddGoalContribution;
use App\Actions\Goals\CreateGoal;
use App\Actions\Goals\DeleteGoalContribution;
use App\Actions\Goals\UpdateGoal;
use App\Actions\Goals\UpdateGoalContribution;
use App\Actions\Goals\WithdrawFromGoal;
use App\Http\Requests\Api\Goals\ContributeGoalRequest;
use App\Http\Requests\Api\Goals\StoreGoalRequest;
use App\Http\Resources\Api\GoalResource;
use App\Models\Goal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoalController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $goals = $request->user()->goals()->where('is_active', true)->orderBy('created_at')->get();

        return response()->apiSuccess(GoalResource::collection($goals)->resolve($request));
    }

    public function store(StoreGoalRequest $request, CreateGoal $creator): JsonResponse
    {
        $goal = $creator->handle($request->user(), $request->goalData(), (float) $request->validated('startingAmount', 0));

        return response()->apiSuccess(GoalResource::make($goal)->resolve($request), status: 201);
    }

    /** The goal with its contributions, newest first. */
    public function show(Request $request, string $goal): JsonResponse
    {
        return response()->apiSuccess($this->present($request->user()->goals()->findOrFail($goal), $request));
    }

    public function update(StoreGoalRequest $request, string $goal, UpdateGoal $updater): JsonResponse
    {
        $goal = $updater->handle($request->user(), $request->user()->goals()->findOrFail($goal), $request->goalData());

        return response()->apiSuccess(GoalResource::make($goal->fresh())->resolve($request));
    }

    public function destroy(Request $request, string $goal): JsonResponse
    {
        $request->user()->goals()->findOrFail($goal)->delete();

        return response()->apiSuccess(message: 'Goal deleted.');
    }

    public function contribute(ContributeGoalRequest $request, string $goal, AddGoalContribution $contributor): JsonResponse
    {
        $goal = $request->user()->goals()->findOrFail($goal);

        $contributor->handle($request->user(), $goal, $request->validated('amount'), $request->validated('date'), $request->validated('note'));

        return response()->apiSuccess($this->present($goal, $request), status: 201);
    }

    public function withdraw(ContributeGoalRequest $request, string $goal, WithdrawFromGoal $withdrawer): JsonResponse
    {
        $goal = $request->user()->goals()->findOrFail($goal);

        $withdrawer->handle($request->user(), $goal, $request->validated('amount'), $request->validated('date'), $request->validated('note'));

        return response()->apiSuccess($this->present($goal, $request), status: 201);
    }

    /** Corrects an entry; the amount is unsigned and keeps the entry's direction. */
    public function updateContribution(ContributeGoalRequest $request, string $goal, string $contribution, UpdateGoalContribution $updater): JsonResponse
    {
        $goal = $request->user()->goals()->findOrFail($goal);

        $updater->handle($request->user(), $goal->contributions()->findOrFail($contribution), $request->validated());

        return response()->apiSuccess($this->present($goal, $request));
    }

    public function destroyContribution(Request $request, string $goal, string $contribution, DeleteGoalContribution $deleter): JsonResponse
    {
        $goal = $request->user()->goals()->findOrFail($goal);

        $deleter->handle($request->user(), $goal->contributions()->findOrFail($contribution));

        return response()->apiSuccess($this->present($goal, $request));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Goal $goal, Request $request): array
    {
        $goal = $goal->fresh()->load(['contributions' => fn ($query) => $query->latest('contribution_date')->latest()]);

        return GoalResource::make($goal)->resolve($request);
    }
}
