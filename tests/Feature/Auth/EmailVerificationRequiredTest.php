<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

test('signing up on the web sends the verification email', function () {
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ]);

    Notification::assertSentTo(User::where('email', 'ada@example.com')->sole(), VerifyEmail::class);
});

test('signing up through the API sends the verification email', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'password' => 'Password123!',
        'passwordConfirmation' => 'Password123!',
    ])->assertCreated();

    Notification::assertSentTo(User::where('email', 'ada@example.com')->sole(), VerifyEmail::class);
});

test('an unverified user is sent to the verification page on the web', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));
});

test('an unverified user gets 403 from the API\'s finance data but can still use their session', function () {
    Sanctum::actingAs(User::factory()->unverified()->create());

    $this->getJson('/api/v1/accounts')
        ->assertForbidden()
        ->assertJsonPath('message', 'Your email address is not verified.');

    $this->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.emailVerified', false);
});
