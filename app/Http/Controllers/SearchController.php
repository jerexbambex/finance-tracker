<?php

namespace App\Http\Controllers;

use App\Services\GlobalSearch;
use Illuminate\Http\Request;

/** Backs the global command-palette search (Cmd/Ctrl+K). */
class SearchController extends Controller
{
    public function index(Request $request, GlobalSearch $search)
    {
        return response()->json($search->for($request->user(), (string) $request->input('q', '')));
    }
}
