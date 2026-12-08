<?php

namespace App\Http\Controllers;

use App\Currency;
use App\Services\FinancialReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\LaravelPdf\Facades\Pdf;

class ReportsController extends Controller
{
    public function index(Request $request)
    {
        [$startDate, $endDate] = $this->resolveRange($request);

        return Inertia::render('reports/Index', [
            ...$this->buildReportData(auth()->user(), $startDate, $endDate),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencies' => $this->currencyMeta(),
        ]);
    }

    public function pdf(Request $request)
    {
        [$startDate, $endDate] = $this->resolveRange($request);

        $data = $this->buildReportData(auth()->user(), $startDate, $endDate);

        $filename = 'financial-report_'.$startDate.'_to_'.$endDate.'.pdf';

        return Pdf::view('reports.pdf', [
            ...$data,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'currencies' => $this->currencyMeta(),
            'generatedAt' => now(),
        ])
            ->driver('dompdf')
            ->format('a4')
            ->inline($filename);
    }

    /**
     * Resolve and clamp the requested date range (defaults to the current month).
     *
     * @return array{0:string,1:string}
     */
    protected function resolveRange(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $startDate = $validated['start_date'] ?? now()->startOfMonth()->toDateString();
        $endDate = $validated['end_date'] ?? now()->endOfMonth()->toDateString();

        return [$startDate, $endDate];
    }

    protected function currencyMeta()
    {
        return collect(Currency::cases())->mapWithKeys(fn ($c) => [
            $c->value => ['symbol' => $c->symbol(), 'label' => $c->label()],
        ]);
    }

    protected function buildReportData($user, string $startDate, string $endDate): array
    {
        return app(FinancialReport::class)->for($user, $startDate, $endDate);
    }
}
