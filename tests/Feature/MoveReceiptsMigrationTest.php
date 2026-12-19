<?php

use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Moving receipts to the private disk deletes the originals, so it must
 * never do that for one it couldn't copy.
 */
beforeEach(function () {
    Storage::fake('public');
    Storage::fake('receipts');
});

function publicReceipt(int $id): void
{
    Storage::disk('public')->put("{$id}/r.jpg", "receipt {$id}");
    DB::table('media')->insert([
        'id' => $id, 'uuid' => (string) Str::uuid(), 'model_type' => Transaction::class, 'model_id' => (string) Str::uuid(),
        'collection_name' => 'receipts', 'name' => 'r', 'file_name' => 'r.jpg', 'mime_type' => 'image/jpeg',
        'disk' => 'public', 'conversions_disk' => 'public', 'size' => 9, 'manipulations' => '[]',
        'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]',
    ]);
}

function moveReceipts(string $direction = 'up'): void
{
    (require database_path('migrations/2026_12_19_000001_move_receipts_to_private_disk.php'))->{$direction}();
}

test('receipts move to the private disk, and back', function () {
    publicReceipt(7);

    moveReceipts();

    expect(Storage::disk('receipts')->get('7/r.jpg'))->toBe('receipt 7')
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(DB::table('media')->where('id', 7)->first(['disk', 'conversions_disk']))->toEqual((object) ['disk' => 'receipts', 'conversions_disk' => 'receipts']);

    moveReceipts('down');

    expect(Storage::disk('public')->get('7/r.jpg'))->toBe('receipt 7')
        ->and(DB::table('media')->where('id', 7)->value('disk'))->toBe('public');
});

test('a receipt that cannot be written keeps its original, and a second run moves it', function () {
    publicReceipt(7);
    publicReceipt(8);
    Storage::disk('receipts')->makeDirectory('8/r.jpg'); // a folder in the file's place: the write fails

    expect(fn () => moveReceipts())->toThrow(RuntimeException::class, 'Could not copy receipt 8/r.jpg');

    expect(Storage::disk('public')->get('8/r.jpg'))->toBe('receipt 8')
        ->and(DB::table('media')->orderBy('id')->pluck('disk', 'id')->all())->toBe([7 => 'receipts', 8 => 'public']);

    Storage::disk('receipts')->deleteDirectory('8/r.jpg');
    moveReceipts();

    expect(Storage::disk('receipts')->get('7/r.jpg'))->toBe('receipt 7')
        ->and(Storage::disk('receipts')->get('8/r.jpg'))->toBe('receipt 8')
        ->and(DB::table('media')->where('disk', 'public')->count())->toBe(0);
});

test('a receipt that cannot be read keeps its original', function () {
    publicReceipt(7);
    $file = Storage::disk('public')->path('7/r.jpg');
    chmod($file, 0000);

    try {
        expect(fn () => moveReceipts())->toThrow(RuntimeException::class, 'Could not read receipt 7/r.jpg');
    } finally {
        chmod($file, 0644);
    }

    expect(Storage::disk('public')->get('7/r.jpg'))->toBe('receipt 7')
        ->and(DB::table('media')->where('id', 7)->value('disk'))->toBe('public');
})->skip(fn () => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root reads any file');
