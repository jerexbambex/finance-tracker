<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;

const VERIFY_EMAIL_ENDPOINT = '/api/v1/auth/email/verify';

/** The link the verification email sends. */
function verificationLink(User $user, ?DateTimeInterface $expires = null): string
{
    return URL::temporarySignedRoute('verification.verify', $expires ?? now()->addMinutes(60), [
        'id' => $user->getKey(),
        'hash' => sha1($user->getEmailForVerification()), // NOSONAR: Laravel's link format
    ]);
}

test('the app verifies the email with the link from the verification email', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->unverified()->create();
    $session = apiSignIn($user);
    $link = (new VerifyEmail)->toMail($user)->actionUrl;

    $this->withToken($session['accessToken'])
        ->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => $link])
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.emailVerified', true);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatchedTimes(Verified::class, 1);
});

test('a verified email stays verified, without a second event', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->create();
    $session = apiSignIn($user);

    $this->withToken($session['accessToken'])
        ->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => verificationLink($user)])
        ->assertOk()
        ->assertJsonPath('data.emailVerified', true);

    Event::assertNotDispatched(Verified::class);
});

test('an expired link is refused', function () {
    $user = User::factory()->unverified()->create();
    $session = apiSignIn($user);

    $this->withToken($session['accessToken'])
        ->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => verificationLink($user, now()->subMinute())])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('url');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a link with a changed signature is refused', function () {
    $user = User::factory()->unverified()->create();
    $session = apiSignIn($user);

    $this->withToken($session['accessToken'])
        ->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => verificationLink($user).'0'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('url');
});

test('another signed link is not a verification link', function () {
    $user = User::factory()->unverified()->create();
    $session = apiSignIn($user);
    $link = URL::temporarySignedRoute('app-links.apple', now()->addMinutes(60));

    $this->withToken($session['accessToken'])
        ->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => $link])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('url');
});

test('a link to no page at all is refused', function () {
    $user = User::factory()->unverified()->create();
    $session = apiSignIn($user);

    $this->withToken($session['accessToken'])
        ->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => 'https://example.com/nothing/here'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('url');
});

test('the link only verifies the account it was sent to', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->unverified()->create();
    $session = apiSignIn($user);

    $this->withToken($session['accessToken'])
        ->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => verificationLink($other)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['url' => 'different account']);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($other->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a link sent to the old address does not verify a changed email', function () {
    $user = User::factory()->unverified()->create();
    $link = verificationLink($user);
    $user->update(['email' => 'new@example.com']);
    $session = apiSignIn($user);

    $this->withToken($session['accessToken'])
        ->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => $link])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('url');
});

test('verifying needs a sign-in', function () {
    $user = User::factory()->unverified()->create();

    $this->postJson(VERIFY_EMAIL_ENDPOINT, ['url' => verificationLink($user)])
        ->assertUnauthorized();
});
