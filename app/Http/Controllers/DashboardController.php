<?php

namespace App\Http\Controllers;

use App\Currency;
use App\Models\Category;
use App\Services\DashboardSummary;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardSummary $summary)
    {
        $user = $request->user();

        return Inertia::render('dashboard', [
            ...$summary->for($user, $request->query('range')),
            'categories' => Category::where(function ($q) use ($user) {
                $q->whereNull('user_id')->orWhere('user_id', $user->id);
            })->where('is_active', true)->get(),
            'currencies' => collect(Currency::cases())->mapWithKeys(fn ($currency) => [
                $currency->value => ['symbol' => $currency->symbol(), 'label' => $currency->label()],
            ]),
        ]);
    }
}
