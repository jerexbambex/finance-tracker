<?php

use App\Models\User;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->user = User::factory()->create(['phone' => '+2348031234567', 'phone_verified_at' => now()]);
});

test('the phone number logs in, however it is typed', function (string $typed) {
    $this->postJson('/api/v1/auth/login', ['phone' => $typed, 'password' => 'password', 'deviceName' => 'phone'])
        ->assertOk()
        ->assertJsonPath('data.user.id', $this->user->id)
        ->assertJsonPath('data.user.phone', '+2348031234567')
        ->assertJsonStructure(['data' => ['accessToken', 'refreshToken']]);
})->with(['08031234567', '0803 123 4567', '+2348031234567', '2348031234567']);

test('a wrong password or an unknown number is refused on phone', function (string $phone, string $password) {
    $this->postJson('/api/v1/auth/login', ['phone' => $phone, 'password' => $password])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone')
        ->assertJsonMissingValidationErrors('email');
})->with([
    'wrong password' => ['08031234567', 'wrong'],
    'unknown number' => ['08091234567', 'password'],
]);

test('what is not a phone number says so', function () {
    $this->postJson('/api/v1/auth/login', ['phone' => '12345', 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'Enter a valid phone number, such as 0803 123 4567.');
});

test('an email or a phone number is required', function () {
    $this->postJson('/api/v1/auth/login', ['password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'phone']);
});

test('the email still logs in, in any case', function () {
    $this->postJson('/api/v1/auth/login', ['email' => strtoupper($this->user->email), 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.user.id', $this->user->id);
});

test('a two-factor account still gets the challenge', function () {
    $this->user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->postJson('/api/v1/auth/login', ['phone' => '08031234567', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.twoFactorRequired', true)
        ->assertJsonMissingPath('data.accessToken');
});

test('wrong passwords are limited per number, however it is typed', function () {
    foreach (['08031234567', '0803 123 4567', '+2348031234567', '2348031234567', '08031234567'] as $typed) {
        $this->postJson('/api/v1/auth/login', ['phone' => $typed, 'password' => 'wrong'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['phone' => '+234 803 123 4567', 'password' => 'password'])
        ->assertTooManyRequests();
});
