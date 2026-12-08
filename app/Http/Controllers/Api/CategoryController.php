<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\Categories\SaveCategoryRequest;
use App\Http\Resources\Api\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends ApiController
{
    /** The user's own categories and the shared system ones, one per name and type. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['type' => ['nullable', 'in:income,expense']]);

        $categories = Category::query()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $request->user()->id))
            ->where('is_active', true)
            ->when($request->input('type'), fn ($query, string $type) => $query->where('type', $type))
            ->orderBy('name')
            // The user's own copy wins over a system category of the same name.
            ->orderByRaw('user_id IS NULL')
            ->get()
            ->unique(fn (Category $category) => $category->name.'-'.$category->type)
            ->values();

        return response()->apiSuccess(CategoryResource::collection($categories)->resolve($request));
    }

    public function store(SaveCategoryRequest $request): JsonResponse
    {
        $category = $request->user()->categories()->create($request->validated());

        return response()->apiSuccess(CategoryResource::make($category)->resolve($request), status: 201);
    }

    public function update(SaveCategoryRequest $request, string $category): JsonResponse
    {
        $category = $request->user()->categories()->findOrFail($category);
        $category->update($request->validated());

        return response()->apiSuccess(CategoryResource::make($category)->resolve($request));
    }

    /** Hides the category; its past transactions keep it. */
    public function destroy(Request $request, string $category): JsonResponse
    {
        $request->user()->categories()->findOrFail($category)->update(['is_active' => false]);

        return response()->apiSuccess(message: 'Category deleted.');
    }
}
