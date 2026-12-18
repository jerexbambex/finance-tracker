<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * One set of rules for every receipt upload (web and API, scan and attach).
 *
 * `mimes` only looks at the file's content, so a file named `x.html` that
 * starts with `%PDF` passes it; `extensions` checks the name as well. Stored
 * receipts get the extension their content has (see fileName()), and live
 * on a private disk served only through signed URLs.
 */
final class ReceiptUpload
{
    public const TYPES = ['jpg', 'jpeg', 'png', 'pdf'];

    public const MAX_KB = 5120;

    /** @return list<string> */
    public static function rules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            'mimes:'.implode(',', self::TYPES),
            'extensions:'.implode(',', self::TYPES),
            'max:'.self::MAX_KB,
        ];
    }

    /**
     * The client's name cleaned to letters, digits, `-` and `_`, with the
     * extension the content says it is: what the user called it, never
     * something a browser would run.
     */
    public static function fileName(UploadedFile $file): string
    {
        $extension = match ($file->guessExtension()) {
            'jpeg', 'jpg' => 'jpg',
            'png' => 'png',
            default => 'pdf',
        };

        $base = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), '-');

        return (Str::limit($base, 100, '') ?: 'receipt').'.'.$extension;
    }
}
