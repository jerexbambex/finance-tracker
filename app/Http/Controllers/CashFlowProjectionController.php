<?php

namespace App\Http\Controllers;

use App\Currency;
use App\Services\CashFlowProjection;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CashFlowProjectionController extends Controller
{
    public function index(Request $request, CashFlowProjection $projection)
    {
        return Inertia::render('cash-flow/Index', [
            ...$projection->for($request->user()),
            'currencies' => collect(Currency::cases())->mapWithKeys(fn ($c) => [
                $c->value => ['symbol' => $c->symbol(), 'label' => $c->label()],
            ]),
        ]);
    }
}
