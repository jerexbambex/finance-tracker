<?php

use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

function apiSignIn(User $user, string $device = 'phone'): array
{
    $data = test()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'deviceName' => $device])
        ->assertOk()
        ->json('data');

    app('auth')->forgetGuards();

    return $data;
}

test('a refresh token is traded for a new pair and the old access token stops working', function () {
    $user = User::factory()->create();
    $first = apiSignIn($user);

    $second = $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $first['refreshToken']])
        ->assertOk()
        ->json('data');

    expect($second['refreshToken'])->not->toBe($first['refreshToken']);

    $this->withToken($first['accessToken'])->getJson('/api/v1/auth/me')->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($second['accessToken'])->getJson('/api/v1/auth/me')->assertOk();
});

test('replaying a used refresh token ends that sign-in', function () {
    $user = User::factory()->create();
    $first = apiSignIn($user);
    $second = $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $first['refreshToken']])->json('data');

    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $first['refreshToken']])->assertUnauthorized();

    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $second['refreshToken']])->assertUnauthorized();
    $this->withToken($second['accessToken'])->getJson('/api/v1/auth/me')->assertUnauthorized();
});

test('expired or malformed refresh tokens are refused', function () {
    $user = User::factory()->create();
    $session = apiSignIn($user);
    RefreshToken::query()->update(['expires_at' => now()->subMinute()]);

    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $session['refreshToken']])->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => 'garbage'])->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => explode('|', $session['refreshToken'])[0].'|wrong'])->assertUnauthorized();
});

test('an access token expires after fifteen minutes', function () {
    $session = apiSignIn(User::factory()->create());

    $this->travel(16)->minutes();

    $this->withToken($session['accessToken'])->getJson('/api/v1/auth/me')->assertUnauthorized();
});

test('signing out ends this device only', function () {
    $user = User::factory()->create();
    $phone = apiSignIn($user, 'phone');
    $tablet = apiSignIn($user, 'tablet');

    $this->withToken($phone['accessToken'])->postJson('/api/v1/auth/logout')->assertOk();
    app('auth')->forgetGuards();

    $this->withToken($phone['accessToken'])->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $phone['refreshToken']])->assertUnauthorized();

    app('auth')->forgetGuards();
    $this->withToken($tablet['accessToken'])->getJson('/api/v1/auth/me')->assertOk();
    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $tablet['refreshToken']])->assertOk();
});

test('an unverified user can ask for a new verification email', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    $session = apiSignIn($user);

    $this->withToken($session['accessToken'])
        ->postJson('/api/v1/auth/email/verification-notification')
        ->assertOk();

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('old refresh tokens are pruned a week after they expire', function () {
    $user = User::factory()->create();
    apiSignIn($user);
    apiSignIn($user);
    RefreshToken::query()->first()->update(['expires_at' => now()->subDays(8)]);

    $this->artisan('model:prune', ['--model' => [RefreshToken::class]]);

    expect(RefreshToken::count())->toBe(1);
});
