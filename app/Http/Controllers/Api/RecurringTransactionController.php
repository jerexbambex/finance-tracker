<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\Recurring\SaveRecurringTransactionRequest;
use App\Http\Resources\Api\RecurringTransactionResource;
use App\Models\RecurringTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Schedules that create a transaction on each due date (see the
 * transactions:process-recurring command).
 */
class RecurringTransactionController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $schedules = $request->user()->recurringTransactions()
            ->with(['account', 'category'])
            ->orderByDesc('is_active')
            ->orderBy('next_due_date')
            ->get();

        return response()->apiSuccess(RecurringTransactionResource::collection($schedules)->resolve($request));
    }

    public function store(SaveRecurringTransactionRequest $request): JsonResponse
    {
        $schedule = $request->user()->recurringTransactions()->create($request->recurringData());

        return response()->apiSuccess($this->present($schedule, $request), status: 201);
    }

    public function show(Request $request, string $recurringTransaction): JsonResponse
    {
        return response()->apiSuccess($this->present($request->user()->recurringTransactions()->findOrFail($recurringTransaction), $request));
    }

    public function update(SaveRecurringTransactionRequest $request, string $recurringTransaction): JsonResponse
    {
        $schedule = $request->user()->recurringTransactions()->findOrFail($recurringTransaction);
        $schedule->update($request->recurringData());

        return response()->apiSuccess($this->present($schedule, $request));
    }

    /** Pauses or resumes the schedule. */
    public function toggle(Request $request, string $recurringTransaction): JsonResponse
    {
        $schedule = $request->user()->recurringTransactions()->findOrFail($recurringTransaction);
        $schedule->update(['is_active' => ! $schedule->is_active]);

        return response()->apiSuccess($this->present($schedule, $request));
    }

    public function destroy(Request $request, string $recurringTransaction): JsonResponse
    {
        $request->user()->recurringTransactions()->findOrFail($recurringTransaction)->delete();

        return response()->apiSuccess(message: 'Recurring transaction deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(RecurringTransaction $schedule, Request $request): array
    {
        return RecurringTransactionResource::make($schedule->fresh(['account', 'category']))->resolve($request);
    }
}
