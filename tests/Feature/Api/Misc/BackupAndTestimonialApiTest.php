<?php

use App\Models\Account;
use App\Models\Testimonial;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

test('a backup downloaded from the app restores what is missing, once', function () {
    $account = Account::factory()->for($this->user)->create(['currency' => 'NGN']);
    Transaction::factory()->for($this->user)->for($account)->create(['description' => 'Shoprite', 'currency' => 'NGN', 'type' => 'expense', 'amount' => 4500]);

    $backup = $this->get('/api/v1/exports/all-data')->assertOk()->streamedContent();
    Transaction::where('description', 'Shoprite')->delete();

    $file = fn () => UploadedFile::fake()->createWithContent('backup.json', $backup);

    $this->post('/api/v1/backups/restore', ['file' => $file()], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.restored.transactions', 1);
    expect($this->user->transactions()->where('description', 'Shoprite')->count())->toBe(1);

    $this->post('/api/v1/backups/restore', ['file' => $file()], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.restored', []);
});

test('a file that is not a backup is refused', function () {
    $this->post('/api/v1/backups/restore', ['file' => UploadedFile::fake()->createWithContent('backup.json', '{"hello":1}')], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    $this->post('/api/v1/backups/restore', ['file' => UploadedFile::fake()->create('backup.json', 8193, 'application/json')], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

test('testimonials are written for review, listed and deleted by their author only', function () {
    $id = $this->postJson('/api/v1/testimonials', ['content' => 'Finally I know where my money goes.', 'rating' => 5])
        ->assertCreated()
        ->assertJsonPath('data.approved', false)
        ->json('data.id');

    $this->postJson('/api/v1/testimonials', ['content' => 'x', 'rating' => 6])->assertUnprocessable()->assertJsonValidationErrors('rating');
    $this->getJson('/api/v1/testimonials')->assertOk()->assertJsonCount(1, 'data');

    Sanctum::actingAs(User::factory()->create());
    $this->deleteJson("/api/v1/testimonials/{$id}")->assertNotFound();

    Sanctum::actingAs($this->user);
    $this->deleteJson("/api/v1/testimonials/{$id}")->assertOk();
    expect(Testimonial::count())->toBe(0);
});
