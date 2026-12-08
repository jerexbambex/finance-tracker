<?php

namespace App\Http\Controllers;

use App\Currency;
use App\Services\NetWorthSummary;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NetWorthController extends Controller
{
    public function index(Request $request, NetWorthSummary $summary)
    {
        return Inertia::render('net-worth/Index', [
            ...$summary->for($request->user(), (int) $request->input('range', 90)),
            'currencies' => collect(Currency::cases())->map(fn ($c) => [
                'value' => $c->value,
                'label' => $c->label(),
            ]),
        ]);
    }
}
