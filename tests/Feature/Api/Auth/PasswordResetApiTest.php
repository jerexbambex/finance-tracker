<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

function resetPayload(User $user, array $overrides = []): array
{
    // Making a token replaces the user's last one, so only make one when none is given.
    return [
        'token' => $overrides['token'] ?? Password::createToken($user),
        'email' => $user->email,
        'password' => 'N3w-passw0rd!',
        'passwordConfirmation' => 'N3w-passw0rd!',
        ...$overrides,
    ];
}

test('a password is reset with the token from the email', function () {
    Event::fake([PasswordReset::class]);
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/reset-password', resetPayload($user))
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(Hash::check('N3w-passw0rd!', $user->fresh()->password))->toBeTrue();
    Event::assertDispatched(PasswordReset::class);
});

test('a reset token works once', function () {
    $user = User::factory()->create();
    $payload = resetPayload($user);

    $this->postJson('/api/v1/auth/reset-password', $payload)->assertOk();
    $this->postJson('/api/v1/auth/reset-password', [...$payload, 'password' => 'An0ther-pass!', 'passwordConfirmation' => 'An0ther-pass!'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');

    expect(Hash::check('N3w-passw0rd!', $user->fresh()->password))->toBeTrue();
});

test('a bad token and an unknown address get the same answer', function () {
    $user = User::factory()->create();

    $badToken = $this->postJson('/api/v1/auth/reset-password', resetPayload($user, ['token' => 'nope']))
        ->assertUnprocessable()
        ->json();
    $unknown = $this->postJson('/api/v1/auth/reset-password', resetPayload($user, ['email' => 'nobody@example.com']))
        ->assertUnprocessable()
        ->json();

    expect($badToken)->toBe($unknown)->and(array_keys($badToken['errors']))->toBe(['token']);
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('the new password must follow the password rules and match its confirmation', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/reset-password', resetPayload($user, ['passwordConfirmation' => 'different']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    // A rejected password leaves the token usable.
    $token = Password::createToken($user);
    $this->postJson('/api/v1/auth/reset-password', resetPayload($user, ['token' => $token, 'password' => 'x', 'passwordConfirmation' => 'x']))
        ->assertUnprocessable();
    $this->postJson('/api/v1/auth/reset-password', resetPayload($user, ['token' => $token]))->assertOk();
});

test('resetting from the app signs the app out everywhere', function () {
    $user = User::factory()->create();
    $session = apiSignIn($user);

    $this->postJson('/api/v1/auth/reset-password', resetPayload($user))->assertOk();

    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $session['refreshToken']])->assertUnauthorized();
    $this->withToken($session['accessToken'])->getJson('/api/v1/auth/me')->assertUnauthorized();
});
