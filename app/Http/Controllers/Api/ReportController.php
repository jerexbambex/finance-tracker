<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ExportController as WebExports;
use App\Http\Controllers\ReportsController as WebReports;
use App\Services\FinancialReport;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports and downloads. The files are made by the same code as the web's,
 * so a PDF or CSV from the app matches one from the website.
 */
class ReportController extends ApiController
{
    public function index(Request $request, FinancialReport $report): JsonResponse
    {
        [$start, $end] = $this->range($request);

        return response()->apiSuccess([
            'startDate' => $start,
            'endDate' => $end,
            ...CamelKeys::apply($report->for($request->user(), $start, $end)),
        ]);
    }

    /** The report as a PDF. */
    public function pdf(Request $request, WebReports $reports): Response
    {
        [$start, $end] = $this->range($request);
        $request->merge(['start_date' => $start, 'end_date' => $end]);

        return $reports->pdf($request)->toResponse($request);
    }

    /** Transactions as a CSV file, with the same filters as the transaction list. */
    public function transactionsCsv(Request $request, WebExports $exports): Response
    {
        $this->filters($request);

        return $exports->transactions($request);
    }

    /** A printable statement of transactions as a PDF (at most 500 rows; totals cover them all). */
    public function statementPdf(Request $request, WebExports $exports): Response
    {
        $this->filters($request);

        return $exports->statement($request)->toResponse($request);
    }

    /** Everything the user has, as one JSON file: their copy of their data. */
    public function allData(Request $request, WebExports $exports): Response
    {
        return $exports->allData();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Request $request): array
    {
        $validated = $request->validate([
            'startDate' => ['nullable', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
        ]);

        return [
            $validated['startDate'] ?? now()->startOfMonth()->toDateString(),
            $validated['endDate'] ?? now()->endOfMonth()->toDateString(),
        ];
    }

    /** Validates the camelCase filters and hands them to the web export in its own names. */
    private function filters(Request $request): void
    {
        $user = $request->user();
        $validated = $request->validate([
            'accountId' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('user_id', $user->id)],
            'categoryId' => ['nullable', 'uuid'],
            'type' => ['nullable', Rule::in(['income', 'expense', 'refund', 'transfer', 'opening', 'adjustment', 'neutral'])],
            'currency' => ['nullable', 'string', 'size:3'],
            'dateFrom' => ['nullable', 'date'],
            'dateTo' => ['nullable', 'date', 'after_or_equal:dateFrom'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $request->replace(array_filter([
            'account_id' => $validated['accountId'] ?? null,
            'category_id' => $validated['categoryId'] ?? null,
            'type' => $validated['type'] ?? null,
            'currency' => isset($validated['currency']) ? strtoupper($validated['currency']) : null,
            'date_from' => $validated['dateFrom'] ?? null,
            'date_to' => $validated['dateTo'] ?? null,
            'search' => $validated['search'] ?? null,
        ]));
    }
}
