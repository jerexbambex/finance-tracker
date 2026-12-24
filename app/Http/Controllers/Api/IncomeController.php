<?php

namespace App\Http\Controllers\Api;

use App\Actions\Income\ConfirmMoneyIn;
use App\Currency;
use App\Models\IncomeAnswer;
use App\Services\Income\IncomeBasis;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** The income the user declares, and which of the money in is income. */
class IncomeController extends ApiController
{
    public function show(Request $request, IncomeBasis $basis): JsonResponse
    {
        $validated = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = isset($validated['month']) ? Carbon::parse($validated['month'].'-01') : null;

        return response()->apiSuccess(CamelKeys::apply($basis->for($request->user(), $month)));
    }

    /** Sets what the user earns a month; a null amount clears it. */
    public function update(Request $request, IncomeBasis $basis): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['present', 'nullable', 'numeric', 'min:0.01', 'max:999999999999'],
            'currency' => ['nullable', 'string', Rule::enum(Currency::class)],
        ]);

        $request->user()->declareIncome($validated['amount'], $validated['currency'] ?? null);

        return response()->apiSuccess(CamelKeys::apply($basis->for($request->user())));
    }

    /** Says what up to 200 recorded credits are. */
    public function confirm(Request $request, ConfirmMoneyIn $confirm): JsonResponse
    {
        $validated = $request->validate([
            'answers' => ['required', 'array', 'min:1', 'max:200'],
            'answers.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'answers.*.answer' => ['required', 'string', Rule::in(IncomeAnswer::ANSWERS)],
        ]);

        return response()->apiSuccess($confirm->handle($request->user(), array_column($validated['answers'], 'answer', 'id')));
    }
}
