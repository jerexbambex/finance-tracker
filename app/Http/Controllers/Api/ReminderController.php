<?php

namespace App\Http\Controllers\Api;

use App\Actions\Reminders\CompleteReminder;
use App\Http\Requests\Api\Reminders\SaveReminderRequest;
use App\Http\Resources\Api\ReminderResource;
use App\Http\Resources\Api\TransactionResource;
use App\Models\Reminder;
use App\Services\Bills\BillMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Bill reminders: things to pay by a date, unlike recurring transactions, which record themselves. */
class ReminderController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['completed' => ['nullable', 'boolean'], 'status' => ['nullable', Rule::in(['overdue', 'today', 'soon', 'upcoming', 'completed'])]]);

        $reminders = $request->user()->reminders()
            ->with(['category', 'payment:id,reminder_id'])
            ->when($request->has('completed'), fn ($query) => $query->where('is_completed', $request->boolean('completed')))
            ->orderBy('due_date')
            ->get();

        $data = collect(ReminderResource::collection($reminders)->resolve($request))
            ->when($request->filled('status'), fn ($items) => $items->where('status', $request->input('status')))
            ->values();

        return response()->apiSuccess($data);
    }

    public function store(SaveReminderRequest $request): JsonResponse
    {
        $reminder = $request->user()->reminders()->create($request->reminderData());

        return response()->apiSuccess($this->present($reminder, $request), status: 201);
    }

    public function show(Request $request, string $reminder): JsonResponse
    {
        return response()->apiSuccess($this->present($request->user()->reminders()->findOrFail($reminder), $request));
    }

    public function update(SaveReminderRequest $request, string $reminder): JsonResponse
    {
        $model = $request->user()->reminders()->findOrFail($reminder);
        $model->update($request->reminderData());

        return response()->apiSuccess($this->present($model, $request));
    }

    /** Marks it done; a recurring reminder's next occurrence comes back as "next". */
    public function complete(Request $request, string $reminder, CompleteReminder $completer): JsonResponse
    {
        $model = $request->user()->reminders()->findOrFail($reminder);
        $next = $completer->handle($model);

        return response()->apiSuccess([
            'reminder' => $this->present($model, $request),
            'next' => $next ? $this->present($next, $request) : null,
        ]);
    }

    /**
     * Expenses that may already be this bill's payment, so marking it paid
     * can record one of them (POST /transactions/{id}/bill) instead of
     * adding the expense again.
     */
    public function matches(Request $request, string $reminder, BillMatcher $matcher): JsonResponse
    {
        $model = $request->user()->reminders()->findOrFail($reminder);

        return response()->apiSuccess(TransactionResource::collection($matcher->forReminder($model))->resolve($request));
    }

    public function destroy(Request $request, string $reminder): JsonResponse
    {
        $request->user()->reminders()->findOrFail($reminder)->delete();

        return response()->apiSuccess(message: 'Reminder deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Reminder $reminder, Request $request): array
    {
        return ReminderResource::make($reminder->fresh(['category', 'payment:id,reminder_id']))->resolve($request);
    }
}
