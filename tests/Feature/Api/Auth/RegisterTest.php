<?php

use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Support\Facades\Notification;

test('registering creates the user and signs in', function () {
    Notification::fake();

    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'password' => 'Password123!',
        'passwordConfirmation' => 'Password123!',
        'deviceName' => 'Pixel 9',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.tokenType', 'Bearer')
        ->assertJsonPath('data.user.email', 'ada@example.com')
        ->assertJsonPath('data.user.emailVerified', false);

    $user = User::where('email', 'ada@example.com')->sole();
    Notification::assertSentTo($user, WelcomeNotification::class);
    expect($user->tokens()->sole()->name)->toBe('Pixel 9');

    $this->withToken($response->json('data.accessToken'))
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

test('registering uses the web sign-up rules', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada',
        'email' => 'taken@example.com',
        'password' => 'Password123!',
        'passwordConfirmation' => 'different',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

test('registering stores the email in lower case, as the web sign-up does', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada Obi',
        'email' => 'Ada@Example.com',
        'password' => 'N3w-passw0rd!',
        'passwordConfirmation' => 'N3w-passw0rd!',
    ])->assertCreated();

    expect(User::where('email', 'ada@example.com')->exists())->toBeTrue();
});
