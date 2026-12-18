<?php

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Media\SignedUrlGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('receipts');
    $this->user = User::factory()->create();
    $this->account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    $this->purchase = Transaction::factory()->for($this->user)->for($this->account)->create(['type' => 'expense', 'currency' => 'NGN']);
});

function attachReceiptAs(User $user, Transaction $purchase, UploadedFile $file): TestResponse
{
    Sanctum::actingAs($user);

    return test()->post("/api/v1/transactions/{$purchase->id}/receipt", ['receipt' => $file], ['Accept' => 'application/json']);
}

test('a file named like a web page is refused, even when its content is a PDF', function () {
    // A real file: a fake one reports a type from its name, and `mimes` reads the content.
    $path = tempnam(sys_get_temp_dir(), 'receipt');
    file_put_contents($path, "%PDF-1.4\n<html><script>alert(document.cookie)</script></html>");
    $page = new UploadedFile($path, 'receipt.html', null, null, true);

    attachReceiptAs($this->user, $this->purchase, $page)
        ->assertStatus(422)
        ->assertJsonValidationErrors('receipt');

    expect($this->purchase->fresh()->getFirstMedia('receipts'))->toBeNull();
});

test('receipts are kept off the public disk, named for what they contain', function () {
    attachReceiptAs($this->user, $this->purchase, UploadedFile::fake()->image('Shoprite receipt (1).png'))
        ->assertOk()
        ->assertJsonPath('data.receipt.name', 'Shoprite-receipt-1.png');

    $media = $this->purchase->fresh()->getFirstMedia('receipts');

    expect($media->disk)->toBe('receipts');
    Storage::disk('receipts')->assertExists("{$media->id}/Shoprite-receipt-1.png");
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('a new receipt replaces the old one only once it is stored', function () {
    attachReceiptAs($this->user, $this->purchase, UploadedFile::fake()->image('first.jpg'))->assertOk();
    attachReceiptAs($this->user, $this->purchase, UploadedFile::fake()->create('notes.txt', 1, 'text/plain'))->assertStatus(422);

    expect($this->purchase->fresh()->getFirstMedia('receipts')?->file_name)->toBe('first.jpg');

    attachReceiptAs($this->user, $this->purchase, UploadedFile::fake()->image('second.jpg'))->assertOk();

    expect($this->purchase->fresh()->getMedia('receipts')->pluck('file_name')->all())->toBe(['second.jpg']);
});

test('receipt links are signed and expire', function () {
    Storage::forgetDisk('receipts'); // the real disk, which signs its links

    $media = (new Media)->forceFill([
        'id' => 7, 'disk' => 'receipts', 'conversions_disk' => 'receipts', 'collection_name' => 'receipts',
        'name' => 'r', 'file_name' => 'r.jpg', 'mime_type' => 'image/jpeg', 'size' => 1,
    ]);

    $url = $media->getFullUrl();
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect(parse_url($url, PHP_URL_PATH))->toBe('/files/receipts/7/r.jpg')
        ->and($query)->toHaveKeys(['expires', 'signature'])
        ->and((int) $query['expires'])->toBeLessThanOrEqual(now()->addMinutes(SignedUrlGenerator::MINUTES)->getTimestamp());
});

test('a receipt is only served through a signed link, and sandboxed', function () {
    Storage::disk('receipts')->put('9/r.jpg', 'jpeg bytes');

    $this->get('/files/receipts/9/r.jpg')->assertForbidden();

    $this->get(URL::temporarySignedRoute('storage.receipts', now()->addMinutes(5), ['path' => '9/r.jpg'], absolute: false))
        ->assertOk()
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
});

test('deleting the account deletes its receipts', function () {
    attachReceiptAs($this->user, $this->purchase, UploadedFile::fake()->image('r.jpg'))->assertOk();
    $media = $this->purchase->fresh()->getFirstMedia('receipts');

    $this->user->delete();

    expect(Media::find($media->id))->toBeNull();
    Storage::disk('receipts')->assertMissing("{$media->id}/r.jpg");
});
