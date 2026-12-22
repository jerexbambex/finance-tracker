<?php

use App\Actions\Auth\SignOutAppDevices;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Notifications\LogInCode;
use App\Services\Auth\PinLogin;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\Fakes\FakeSms;

beforeEach(function () {
    Notification::fake();
    $this->sms = FakeSms::bind();
    $this->user = User::factory()->create([
        'phone' => '+2348031234567',
        'phone_verified_at' => now(),
        'pin' => '482913',
        'pin_set_at' => now(),
    ]);
});

/** Logs in with the password and trusts the phone, as the app does. */
function logInTrusting(string $deviceName = 'Pixel 9'): array
{
    return test()->postJson('/api/v1/auth/login', [
        'email' => test()->user->email,
        'password' => 'password',
        'deviceName' => $deviceName,
        'trustDevice' => true,
    ])->assertOk()->json('data');
}

/** The last log-in code emailed to the user. */
function emailedLogInCode(): string
{
    $code = '';
    Notification::assertSentTo(test()->user, LogInCode::class, function (LogInCode $mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    return $code;
}

/** Starts on a new phone with the email and enters the emailed code; returns the challenge. */
function newPhoneChallenge(): string
{
    $challenge = test()->postJson('/api/v1/auth/login/start', ['email' => test()->user->email])
        ->assertOk()
        ->assertJsonPath('data.method', 'code')
        ->json('data.challengeToken');

    test()->postJson('/api/v1/auth/login/code', ['challengeToken' => $challenge, 'code' => emailedLogInCode()])
        ->assertOk()
        ->assertJsonPath('data.verified', true);

    return $challenge;
}

test('logging in with the password can trust the phone', function () {
    $data = logInTrusting();

    expect($data['deviceToken'])->toBeString()->toHaveLength(64)
        ->and(TrustedDevice::where('user_id', $this->user->id)->count())->toBe(1)
        ->and(TrustedDevice::first()->token_hash)->toBe(hash('sha256', $data['deviceToken']))
        ->and(TrustedDevice::first()->family_id)->not->toBeNull();

    $this->postJson('/api/v1/auth/login', ['email' => $this->user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonMissingPath('data.deviceToken');
});

test('signing up can trust the phone', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'password' => 'Password123!',
        'passwordConfirmation' => 'Password123!',
        'trustDevice' => true,
    ])->assertCreated()
        ->assertJsonPath('data.user.hasPin', false)
        ->assertJsonStructure(['data' => ['deviceToken']]);
});

test('a trusted phone logs in with the PIN alone', function () {
    $deviceToken = logInTrusting()['deviceToken'];

    $this->postJson('/api/v1/auth/login/start', ['phone' => '0803 123 4567', 'deviceToken' => $deviceToken])
        ->assertOk()
        ->assertExactJson(['success' => true, 'data' => ['method' => 'pin']]);
    expect($this->sms->sent)->toBeEmpty();

    $this->postJson('/api/v1/auth/login/pin', ['phone' => '0803 123 4567', 'deviceToken' => $deviceToken, 'pin' => '482913'])
        ->assertOk()
        ->assertJsonPath('data.user.id', $this->user->id)
        ->assertJsonPath('data.user.hasPin', true)
        ->assertJsonStructure(['data' => ['accessToken', 'refreshToken']])
        ->assertJsonMissingPath('data.deviceToken');
});

test('a new phone gets an emailed code, then logs in with the PIN and is trusted', function () {
    $start = $this->postJson('/api/v1/auth/login/start', ['email' => strtoupper($this->user->email)])
        ->assertOk()
        ->assertJsonPath('data.method', 'code')
        ->assertJsonPath('data.expiresIn', 600)
        ->json('data');

    expect($start['sentTo'])->toBe(PinLogin::maskEmail($this->user->email));

    // The PIN isn't taken before the code.
    $this->postJson('/api/v1/auth/login/pin', ['challengeToken' => $start['challengeToken'], 'pin' => '482913'])
        ->assertUnauthorized();

    $this->postJson('/api/v1/auth/login/code', ['challengeToken' => $start['challengeToken'], 'code' => emailedLogInCode()])
        ->assertOk();

    $deviceToken = $this->postJson('/api/v1/auth/login/pin', ['challengeToken' => $start['challengeToken'], 'pin' => '482913', 'deviceName' => 'iPhone 16'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['accessToken', 'refreshToken', 'deviceToken']])
        ->json('data.deviceToken');

    expect(TrustedDevice::where('user_id', $this->user->id)->value('name'))->toBe('iPhone 16');
    $this->postJson('/api/v1/auth/login/start', ['email' => $this->user->email, 'deviceToken' => $deviceToken])
        ->assertJsonPath('data.method', 'pin');

    // The challenge is used up.
    $this->postJson('/api/v1/auth/login/pin', ['challengeToken' => $start['challengeToken'], 'pin' => '482913'])
        ->assertUnauthorized();
});

test('a typed number is texted the code, or emailed it when the text fails', function () {
    $this->postJson('/api/v1/auth/login/start', ['phone' => '0803 123 4567'])
        ->assertOk()
        ->assertJsonPath('data.method', 'code')
        ->assertJsonPath('data.sentTo', '+234 ••• ••• 4567');

    expect($this->sms->sent)->toHaveCount(1)
        ->and($this->sms->sent[0]['to'])->toBe('+2348031234567')
        ->and($this->sms->lastCode())->toHaveLength(6);
    Notification::assertNothingSent();

    $this->sms->fails = true;

    $this->postJson('/api/v1/auth/login/start', ['phone' => '08031234567'])
        ->assertOk()
        ->assertJsonPath('data.sentTo', PinLogin::maskEmail($this->user->email));
    Notification::assertSentTo($this->user, LogInCode::class);
});

test('a wrong code says so, and five end the challenge', function () {
    $challenge = $this->postJson('/api/v1/auth/login/start', ['email' => $this->user->email])->json('data.challengeToken');
    $wrong = emailedLogInCode() === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $try) {
        $this->postJson('/api/v1/auth/login/code', ['challengeToken' => $challenge, 'code' => $wrong])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', "That code isn't right. Check it and try again.");
        $this->travel(1)->minutes();
    }

    $this->postJson('/api/v1/auth/login/code', ['challengeToken' => $challenge, 'code' => $wrong])
        ->assertJsonPath('errors.code.0', 'Too many wrong codes. Ask for a new one.');
    $this->travel(1)->minutes();
    $this->postJson('/api/v1/auth/login/code', ['challengeToken' => $challenge, 'code' => emailedLogInCode()])
        ->assertJsonPath('errors.code.0', 'This code has expired. Ask for a new one.');
});

test('with no PIN, no account or a locked PIN, the password is asked for', function () {
    $this->postJson('/api/v1/auth/login/start', ['email' => 'nobody@example.com'])
        ->assertExactJson(['success' => true, 'data' => ['method' => 'password']]);

    $noPin = User::factory()->create();
    $this->postJson('/api/v1/auth/login/start', ['email' => $noPin->email])
        ->assertExactJson(['success' => true, 'data' => ['method' => 'password']]);

    $this->user->forceFill(['pin_failures' => PinLogin::MAX_PIN_FAILURES])->save();
    $this->postJson('/api/v1/auth/login/start', ['email' => $this->user->email])
        ->assertJsonPath('data.method', 'password')
        ->assertJsonPath('data.pinLocked', true);

    Notification::assertNothingSent();
});

test('wrong PINs count, and five in a row lock the PIN, even against the right one', function () {
    $deviceToken = logInTrusting()['deviceToken'];
    $send = fn (string $pin) => $this->postJson('/api/v1/auth/login/pin', ['email' => $this->user->email, 'deviceToken' => $deviceToken, 'pin' => $pin]);

    foreach ([4, 3, 2, 1] as $left) {
        $send('000000')->assertUnprocessable()
            ->assertJsonPath('errors.pin.0', "That PIN isn't right. {$left} ".($left === 1 ? 'try' : 'tries').' left.');
        $this->travel(1)->minutes();
    }

    // Locked: 423, so the app turns to the password.
    $send('000000')->assertStatus(423)->assertJsonPath('errors.pin.0', PinLogin::LOCKED);
    $this->travel(1)->minutes();
    $send('482913')->assertStatus(423)->assertJsonPath('errors.pin.0', PinLogin::LOCKED);

    expect($this->user->fresh()->pin_failures)->toBe(PinLogin::MAX_PIN_FAILURES);
});

test('the right PIN clears the wrong ones before it', function () {
    $deviceToken = logInTrusting()['deviceToken'];
    $send = fn (string $pin) => $this->postJson('/api/v1/auth/login/pin', ['email' => $this->user->email, 'deviceToken' => $deviceToken, 'pin' => $pin]);

    $send('000000')->assertUnprocessable();
    $send('482913')->assertOk();

    expect($this->user->fresh()->pin_failures)->toBe(0);
});

test('a trusted phone of an account with no PIN is told to use the password', function () {
    $deviceToken = logInTrusting()['deviceToken'];
    $this->user->forceFill(['pin' => null])->save();

    $this->postJson('/api/v1/auth/login/pin', ['email' => $this->user->email, 'deviceToken' => $deviceToken, 'pin' => '482913'])
        ->assertStatus(423)
        ->assertJsonPath('errors.pin.0', 'This account has no PIN yet. Log in with your password to set one.');
});

test('a phone the account does not trust cannot send the PIN', function () {
    $otherPhone = TrustedDevice::issue(User::factory()->create(), 'Their phone');

    foreach (['made-up-token', $otherPhone] as $deviceToken) {
        $this->postJson('/api/v1/auth/login/pin', ['email' => $this->user->email, 'deviceToken' => $deviceToken, 'pin' => '482913'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deviceToken');
    }

    expect($this->user->fresh()->pin_failures)->toBe(0);
});

test('a trusted phone skips two-factor; a new one answers it after the PIN and is trusted', function () {
    $secret = app(Google2FA::class)->generateSecretKey();
    $this->user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $twoFactor = $this->postJson('/api/v1/auth/login/pin', ['challengeToken' => newPhoneChallenge(), 'pin' => '482913'])
        ->assertOk()
        ->assertJsonPath('data.twoFactorRequired', true)
        ->assertJsonMissingPath('data.deviceToken')
        ->json('data.challengeToken');

    $deviceToken = $this->postJson('/api/v1/auth/two-factor-challenge', [
        'challengeToken' => $twoFactor,
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ])->assertOk()->json('data.deviceToken');

    expect($deviceToken)->toBeString();

    $this->postJson('/api/v1/auth/login/pin', ['email' => $this->user->email, 'deviceToken' => $deviceToken, 'pin' => '482913'])
        ->assertOk()
        ->assertJsonMissingPath('data.twoFactorRequired')
        ->assertJsonStructure(['data' => ['accessToken']]);
});

test('turning two-factor on in the app forgets the phones trusted before, except that one', function () {
    $first = logInTrusting('First');
    $second = logInTrusting('Second');
    TrustedDevice::issue(User::factory()->create(), 'Someone else');

    $secret = $this->withToken($first['accessToken'])->postJson('/api/v1/auth/two-factor', ['password' => 'password'])
        ->assertOk()->json('data.secret');
    expect(TrustedDevice::count())->toBe(3); // not on until it's confirmed

    $this->withToken($first['accessToken'])->postJson('/api/v1/auth/two-factor/confirm', [
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ])->assertOk();

    expect(TrustedDevice::pluck('name')->sort()->values()->all())->toBe(['First', 'Someone else']);
    $this->postJson('/api/v1/auth/login/pin', ['email' => $this->user->email, 'deviceToken' => $second['deviceToken'], 'pin' => '482913'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deviceToken');
});

test('turning two-factor on from the website forgets every trusted phone', function () {
    logInTrusting();
    $secret = app(Google2FA::class)->generateSecretKey();
    $this->user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt('[]'),
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->actingAs($this->user, 'web')
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertSessionHasNoErrors();

    expect($this->user->fresh()->two_factor_confirmed_at)->not->toBeNull()
        ->and(TrustedDevice::count())->toBe(0);
});

test('a wrong code does not give the code more time', function () {
    $challenge = $this->postJson('/api/v1/auth/login/start', ['email' => $this->user->email])->json('data.challengeToken');
    $code = emailedLogInCode();

    $this->travel(9)->minutes();
    $this->postJson('/api/v1/auth/login/code', ['challengeToken' => $challenge, 'code' => $code === '000000' ? '111111' : '000000'])
        ->assertJsonPath('errors.code.0', "That code isn't right. Check it and try again.");

    $this->travel(2)->minutes();
    $this->postJson('/api/v1/auth/login/code', ['challengeToken' => $challenge, 'code' => $code])
        ->assertJsonPath('errors.code.0', 'This code has expired. Ask for a new one.');
});

test('codes are limited for each account', function () {
    foreach (range(1, 3) as $try) {
        $this->postJson('/api/v1/auth/login/start', ['email' => $this->user->email])->assertOk();
    }

    $this->postJson('/api/v1/auth/login/start', ['email' => $this->user->email])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Too many codes were sent. Try again in 10 minutes.');
});

test('signing a phone out forgets it, and a password change forgets every other phone', function () {
    $first = logInTrusting('First');
    $second = logInTrusting('Second');
    $third = logInTrusting('Third');

    $family = TrustedDevice::where('name', 'Third')->value('family_id');
    $this->withToken($first['accessToken'])->deleteJson("/api/v1/auth/devices/{$family}")->assertOk();
    expect(TrustedDevice::pluck('name')->sort()->values()->all())->toBe(['First', 'Second']);

    $this->withToken($first['accessToken'])->putJson('/api/v1/auth/password', [
        'currentPassword' => 'password',
        'password' => 'New-password-123',
        'passwordConfirmation' => 'New-password-123',
    ])->assertOk();
    expect(TrustedDevice::pluck('name')->all())->toBe(['First']);

    app(SignOutAppDevices::class)($this->user);
    expect(TrustedDevice::count())->toBe(0);
});

test('an account keeps ten trusted phones at most', function () {
    foreach (range(1, TrustedDevice::MAX_PER_USER + 2) as $n) {
        TrustedDevice::issue($this->user, "Phone {$n}");
        $this->travel(1)->seconds();
    }

    expect(TrustedDevice::where('user_id', $this->user->id)->count())->toBe(TrustedDevice::MAX_PER_USER)
        ->and(TrustedDevice::where('name', 'Phone 1')->exists())->toBeFalse();
});
