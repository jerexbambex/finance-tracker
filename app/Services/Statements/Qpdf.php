<?php

namespace App\Services\Statements;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Finds qpdf, the command-line tool that opens password-protected statements
 * and cuts long ones, and gives it files to work on.
 */
class Qpdf
{
    /** Its path, or null when it isn't installed. */
    public static function find(): ?string
    {
        return (new ExecutableFinder)->find('qpdf');
    }

    /**
     * Calls $work with the path of a copy of $pdf, in a temporary folder only
     * this process's user can read. Files made next to it go with it.
     *
     * Every file qpdf opens there must be named .pdf: Ubuntu's AppArmor
     * profile for qpdf refuses it anything else in /tmp.
     *
     * @template T
     *
     * @param  callable(string): T  $work
     * @return T
     */
    public static function onCopy(string $pdf, callable $work): mixed
    {
        $folder = sys_get_temp_dir().'/statement-'.Str::random(32);
        File::makeDirectory($folder, 0700);

        try {
            File::put("{$folder}/in.pdf", $pdf);

            return $work("{$folder}/in.pdf");
        } finally {
            File::deleteDirectory($folder);
        }
    }
}
