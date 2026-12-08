<?php

namespace App\Http\Controllers;

use App\Support\Docs\ApiDocs;
use Illuminate\Contracts\View\View;

/** The mobile API reference at /docs/api. */
class ApiDocsController extends Controller
{
    public function __invoke(string $page = 'introduction'): View
    {
        abort_unless(ApiDocs::exists($page), 404);

        $order = ApiDocs::order();
        $position = array_search($page, $order, true);
        $neighbour = fn (int $offset) => ($slug = $order[$position + $offset] ?? null) ? ['slug' => $slug, 'title' => ApiDocs::title($slug)] : null;

        return view('docs.api', [
            'page' => $page,
            'title' => ApiDocs::title($page),
            'section' => ApiDocs::section($page),
            'nav' => ApiDocs::NAV,
            'content' => ApiDocs::render($page),
            'previous' => $neighbour(-1),
            'next' => $neighbour(1),
            'searchIndex' => ApiDocs::searchIndex(),
        ]);
    }
}
