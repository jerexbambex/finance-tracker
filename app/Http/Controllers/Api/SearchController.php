<?php

namespace App\Http\Controllers\Api;

use App\Services\GlobalSearch;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Finds the user's transactions, accounts, budgets, goals and categories by name. */
class SearchController extends ApiController
{
    public function index(Request $request, GlobalSearch $search): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->apiSuccess(CamelKeys::apply($search->for($request->user(), (string) $request->input('q', ''))));
    }
}
