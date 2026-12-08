<?php

namespace App\Services\Statements;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Counts a PDF's pages locally, before anything is sent to Claude.
 *
 * Null when the file can't be parsed: the caller then falls back on the
 * token count, so an unusual PDF is never let through unmetered.
 */
class PageCounter
{
    public function count(string $pdf): ?int
    {
        try {
            $pages = count((new Parser)->parseContent($pdf)->getPages());

            return $pages > 0 ? $pages : null;
        } catch (Throwable) {
            return null;
        }
    }
}
