<?php

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Receipts used to sit on the public disk, at /storage/{media id}/{the
 * client's file name}: readable by anyone with (or guessing) the address,
 * and served as whatever the name's extension said, HTML included. They
 * now live on the private `receipts` disk, reached only through signed,
 * expiring URLs (App\Support\Media\SignedUrlGenerator). This moves the
 * ones already uploaded; each media row's folder holds its file and any
 * conversions.
 *
 * An original is deleted only once its copy is checked. If a file can't be
 * read or written the migration stops there, with that receipt untouched;
 * running it again carries on from it.
 */
return new class extends Migration
{
    /** Files can't be rolled back, so the rows already moved mustn't be either. */
    public $withinTransaction = false;

    public function up(): void
    {
        $this->move('public', 'receipts');
    }

    public function down(): void
    {
        $this->move('receipts', 'public');
    }

    private function move(string $from, string $to): void
    {
        $source = Storage::disk($from);
        $target = Storage::disk($to);

        DB::table('media')
            ->where('collection_name', 'receipts')
            ->where('disk', $from)
            ->chunkById(200, function ($rows) use ($from, $to, $source, $target) {
                foreach ($rows as $row) {
                    $folder = (string) $row->id;

                    foreach ($source->allFiles($folder) as $path) {
                        $this->copy($source, $target, $path);
                    }

                    DB::table('media')->where('id', $row->id)->update([
                        'disk' => $to,
                        'conversions_disk' => $row->conversions_disk === $from ? $to : $row->conversions_disk,
                    ]);

                    $source->deleteDirectory($folder);
                }
            });
    }

    /** Copies one file, or throws: a disk with `throw` off only returns null or false. */
    private function copy(Filesystem $source, Filesystem $target, string $path): void
    {
        $stream = $source->readStream($path);
        if ($stream === null) {
            throw new RuntimeException("Could not read receipt {$path}; its original was kept.");
        }

        try {
            $written = $target->writeStream($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $written || $target->size($path) !== $source->size($path)) {
            throw new RuntimeException("Could not copy receipt {$path}; its original was kept.");
        }
    }
};
