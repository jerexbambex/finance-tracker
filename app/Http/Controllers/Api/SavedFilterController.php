<?php

namespace App\Http\Controllers\Api;

use App\Models\SavedFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Named transaction filters the user keeps to reuse. The filters themselves
 * are stored as given: the app decides what's in them.
 */
class SavedFilterController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->user()->savedFilters()->where('type', 'transaction')->orderBy('name')->get();

        return response()->apiSuccess($filters->map(fn (SavedFilter $filter) => $this->present($filter))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'filters' => ['required', 'array', 'max:30'],
        ]);

        $filter = $request->user()->savedFilters()->create([...$validated, 'type' => 'transaction']);

        return response()->apiSuccess($this->present($filter), status: 201);
    }

    public function destroy(Request $request, string $savedFilter): JsonResponse
    {
        $request->user()->savedFilters()->findOrFail($savedFilter)->delete();

        return response()->apiSuccess(message: 'Filter deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SavedFilter $filter): array
    {
        return [
            'id' => $filter->id,
            'name' => $filter->name,
            'filters' => $filter->filters,
            'createdAt' => $filter->created_at?->toIso8601String(),
        ];
    }
}
