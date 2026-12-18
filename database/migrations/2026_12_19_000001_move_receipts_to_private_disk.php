<?php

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
 */
return new class extends Migration
{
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
                        $stream = $source->readStream($path);
                        if ($stream === null) {
                            continue;
                        }

                        $target->writeStream($path, $stream);
                        if (is_resource($stream)) {
                            fclose($stream);
                        }
                    }

                    DB::table('media')->where('id', $row->id)->update([
                        'disk' => $to,
                        'conversions_disk' => $row->conversions_disk === $from ? $to : $row->conversions_disk,
                    ]);

                    $source->deleteDirectory($folder);
                }
            });
    }
};
