<?php

use App\Models\User;
use App\Notifications\PhoneNumberRemoved;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Fakes\FakeSms;

beforeEach(function () {
    $this->sms = FakeSms::bind();
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

function addPhone(string $typed = '0803 123 4567'): void
{
    test()->postJson('/api/v1/auth/phone', ['phone' => $typed])->assertOk();
    test()->postJson('/api/v1/auth/phone/verify', ['code' => test()->sms->lastCode()])->assertOk();
}

test('the user says whether a number can be added, and has none at first', function () {
    $this->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.phone', null)
        ->assertJsonPath('data.canAddPhone', true);

    FakeSms::bind(available: false);

    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.canAddPhone', false);
});

test('a code is texted to the number, which is added once the code comes back', function () {
    $this->postJson('/api/v1/auth/phone', ['phone' => '0803 123 4567'])
        ->assertOk()
        ->assertJsonPath('data.phone', '+2348031234567')
        ->assertJsonPath('data.expiresIn', 600);

    expect($this->sms->sent)->toHaveCount(1)
        ->and($this->sms->sent[0]['to'])->toBe('+2348031234567')
        ->and($this->user->fresh()->phone)->toBeNull();

    $this->postJson('/api/v1/auth/phone/verify', ['code' => $this->sms->lastCode()])
        ->assertOk()
        ->assertJsonPath('data.phone', '+2348031234567');

    expect($this->user->fresh())
        ->phone->toBe('+2348031234567')
        ->phone_verified_at->not->toBeNull();
});

test('a wrong code is refused, and five throw the code away', function () {
    $this->postJson('/api/v1/auth/phone', ['phone' => '08031234567'])->assertOk();
    $code = $this->sms->lastCode();
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $attempt) {
        $this->postJson('/api/v1/auth/phone/verify', ['code' => $wrong])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }
    $this->postJson('/api/v1/auth/phone/verify', ['code' => $wrong])
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'Too many wrong codes. Ask for a new one.');

    $this->postJson('/api/v1/auth/phone/verify', ['code' => $code])->assertUnprocessable();
    expect($this->user->fresh()->phone)->toBeNull();
});

test('a code expires after ten minutes', function () {
    $this->postJson('/api/v1/auth/phone', ['phone' => '08031234567'])->assertOk();

    $this->travel(11)->minutes();

    $this->postJson('/api/v1/auth/phone/verify', ['code' => $this->sms->lastCode()])
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'This code has expired. Ask for a new one.');
});

test('what is not a mobile number is refused before any text', function () {
    $this->postJson('/api/v1/auth/phone', ['phone' => '12345'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');

    expect($this->sms->sent)->toBeEmpty();
});

test('numbers outside the countries texts go to are refused before any text', function () {
    $this->postJson('/api/v1/auth/phone', ['phone' => '+44 7400 123456'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'We can only text Nigerian numbers for now.');

    expect($this->sms->sent)->toBeEmpty();
});

test('changing the number takes the current password', function () {
    addPhone();

    $this->postJson('/api/v1/auth/phone', ['phone' => '08091234567'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('currentPassword');
    $this->postJson('/api/v1/auth/phone', ['phone' => '08091234567', 'currentPassword' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('currentPassword');
    $this->postJson('/api/v1/auth/phone', ['phone' => '+234 803 123 4567', 'currentPassword' => 'password'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'This number is already on your account.');

    $this->postJson('/api/v1/auth/phone', ['phone' => '08091234567', 'currentPassword' => 'password'])->assertOk();
    $this->postJson('/api/v1/auth/phone/verify', ['code' => $this->sms->lastCode()])->assertOk();

    expect($this->user->fresh()->phone)->toBe('+2348091234567');
});

test('a text that fails, or a server that cannot text, says so on phone and keeps no code', function () {
    $this->sms->fails = true;

    $this->postJson('/api/v1/auth/phone', ['phone' => '08031234567'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', "We couldn't send a text to this number. Try again in a few minutes.");
    $this->postJson('/api/v1/auth/phone/verify', ['code' => '123456'])->assertUnprocessable();

    $this->sms->available = false;

    $this->postJson('/api/v1/auth/phone', ['phone' => '08031234567'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', "Phone numbers can't be added right now.");
});

test('codes are limited per account and per number', function () {
    foreach (range(1, 3) as $attempt) {
        $this->postJson('/api/v1/auth/phone', ['phone' => '08031234567'])->assertOk();
    }
    $this->postJson('/api/v1/auth/phone', ['phone' => '08031234567'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
    expect($this->sms->sent)->toHaveCount(3);

    // Other accounts asking for the same number: two more texts in the hour, then no more.
    foreach (range(1, 3) as $i) {
        Sanctum::actingAs(User::factory()->create());
        $response = $this->postJson('/api/v1/auth/phone', ['phone' => '08031234567']);
        $i <= 2 ? $response->assertOk() : $response->assertUnprocessable();
    }
    expect($this->sms->sent)->toHaveCount(5);
});

test('a number another account had moves to the one that proved it, and that account is told', function () {
    Notification::fake();
    $previous = User::factory()->create(['phone' => '+2348031234567', 'phone_verified_at' => now()->subYear()]);

    addPhone('08031234567');

    expect($this->user->fresh()->phone)->toBe('+2348031234567')
        ->and($previous->fresh())->phone->toBeNull()->phone_verified_at->toBeNull();
    Notification::assertSentTo($previous, PhoneNumberRemoved::class);
});

test('removing the number takes the password', function () {
    addPhone();

    $this->deleteJson('/api/v1/auth/phone')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
    $this->deleteJson('/api/v1/auth/phone', ['password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
    $this->deleteJson('/api/v1/auth/phone', ['password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.phone', null);

    expect($this->user->fresh()->phone)->toBeNull();
});

test('the phone endpoints need a signed-in user', function () {
    app('auth')->forgetGuards();

    $this->withHeader('Authorization', 'Bearer nope')->postJson('/api/v1/auth/phone', ['phone' => '08031234567'])->assertUnauthorized();
});

test('texts go only to accounts with a verified email', function () {
    $unverified = User::factory()->unverified()->create();
    Sanctum::actingAs($unverified);

    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.canAddPhone', false);
    $this->postJson('/api/v1/auth/phone', ['phone' => '0803 123 4567'])->assertForbidden();
    $this->postJson('/api/v1/auth/phone/verify', ['code' => '123456'])->assertForbidden();

    expect($this->sms->sent)->toBe([]);
});
