<?php

namespace App\Http\Controllers\Api;

use App\Currency;
use App\Services\YearWrap;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The user's year in money. */
class YearWrapController extends ApiController
{
    public function __invoke(Request $request, YearWrap $wrap): JsonResponse
    {
        $user = $request->user();
        $thisYear = $user->localToday()->year;
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:'.$thisYear],
            'currency' => ['nullable', 'string', Rule::enum(Currency::class)],
        ]);

        return response()->apiSuccess(CamelKeys::apply(
            $wrap->for($user, (int) ($validated['year'] ?? $thisYear), $validated['currency'] ?? null),
        ));
    }
}
