<?php

use App\Models\Account;
use App\Models\RefreshToken;
use App\Models\User;
use App\Notifications\EmailAddressChanged;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;

function settingsSignIn(User $user, string $device = 'phone'): array
{
    $data = test()->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'deviceName' => $device])
        ->assertOk()
        ->json('data');
    app('auth')->forgetGuards();

    return $data;
}

function settingsAs(array $session): array
{
    app('auth')->forgetGuards();

    return ['Authorization' => 'Bearer '.$session['accessToken']];
}

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'ada@example.com', 'base_currency' => 'USD']);
});

test('the profile is updated, and a new email has to be verified again', function () {
    Notification::fake();
    $session = settingsSignIn($this->user);

    $this->patchJson('/api/v1/auth/profile', ['name' => 'Ada <b>Obi</b>', 'baseCurrency' => 'NGN', 'timezone' => 'Africa/Lagos'], settingsAs($session))
        ->assertOk()
        ->assertJsonPath('data.name', 'Ada Obi')
        ->assertJsonPath('data.baseCurrency', 'NGN')
        ->assertJsonPath('data.timezone', 'Africa/Lagos')
        ->assertJsonPath('data.emailVerified', true);
    expect($this->user->fresh()->onboarding['currency_confirmed_at'])->not->toBeNull();

    $this->patchJson('/api/v1/auth/profile', ['email' => 'ada.obi@example.com', 'currentPassword' => 'password'], settingsAs($session))
        ->assertOk()
        ->assertJsonPath('data.emailVerified', false);
    Notification::assertSentTo($this->user->fresh(), VerifyEmail::class);

    $this->patchJson('/api/v1/auth/profile', ['timezone' => 'Mars/Olympus', 'baseCurrency' => 'XXX'], settingsAs($session))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['timezone', 'baseCurrency']);
});

test('changing the password signs out every other device but this one', function () {
    $phone = settingsSignIn($this->user, 'phone');
    $tablet = settingsSignIn($this->user, 'tablet');

    $this->putJson('/api/v1/auth/password', ['currentPassword' => 'wrong', 'password' => 'N3w-passw0rd!', 'passwordConfirmation' => 'N3w-passw0rd!'], settingsAs($phone))
        ->assertUnprocessable()->assertJsonValidationErrors('currentPassword');

    $this->putJson('/api/v1/auth/password', ['currentPassword' => 'password', 'password' => 'N3w-passw0rd!', 'passwordConfirmation' => 'N3w-passw0rd!'], settingsAs($phone))
        ->assertOk();

    expect(Hash::check('N3w-passw0rd!', $this->user->fresh()->password))->toBeTrue();
    $this->getJson('/api/v1/auth/me', settingsAs($phone))->assertOk();
    $this->getJson('/api/v1/auth/me', settingsAs($tablet))->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $tablet['refreshToken']])->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refreshToken' => $phone['refreshToken']])->assertOk();
});

test('devices are listed and one can be signed out', function () {
    $phone = settingsSignIn($this->user, 'Pixel 9');
    $tablet = settingsSignIn($this->user, 'iPad');
    settingsSignIn(User::factory()->create(), 'Not mine');

    $devices = $this->getJson('/api/v1/auth/devices', settingsAs($phone))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->json('data');
    $ipad = collect($devices)->firstWhere('name', 'iPad');
    expect(collect($devices)->firstWhere('name', 'Pixel 9')['current'])->toBeTrue()
        ->and($ipad['current'])->toBeFalse();

    $this->deleteJson("/api/v1/auth/devices/{$ipad['id']}", [], settingsAs($phone))->assertOk();
    $this->getJson('/api/v1/auth/me', settingsAs($tablet))->assertUnauthorized();
    $this->getJson('/api/v1/auth/devices', settingsAs($phone))->assertJsonCount(1, 'data');

    $other = RefreshToken::where('device_name', 'Not mine')->value('family_id');
    $this->deleteJson("/api/v1/auth/devices/{$other}", [], settingsAs($phone))->assertNotFound();
});

test('a reset link is sent without saying whether the account exists', function () {
    Notification::fake();

    $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ada@example.com'])->assertOk()->json('message');
    $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->json('message');

    expect($known)->toBe($unknown);
    Notification::assertSentTo($this->user, ResetPassword::class);
});

test('deleting the account needs the password and removes everything', function () {
    Account::factory()->for($this->user)->create();
    $session = settingsSignIn($this->user);

    $this->deleteJson('/api/v1/auth/account', ['password' => 'nope'], settingsAs($session))->assertUnprocessable();
    $this->deleteJson('/api/v1/auth/account', ['password' => 'password'], settingsAs($session))->assertOk();

    expect(User::find($this->user->id))->toBeNull()
        ->and(Account::count())->toBe(0)
        ->and(PersonalAccessToken::count())->toBe(0)
        ->and(RefreshToken::count())->toBe(0);
});

test('two-factor sign-in is set up, confirmed, and then asked for at login', function () {
    $session = settingsSignIn($this->user);

    $this->postJson('/api/v1/auth/two-factor', ['password' => 'wrong'], settingsAs($session))->assertUnprocessable();
    $setup = $this->postJson('/api/v1/auth/two-factor', ['password' => 'password'], settingsAs($session))
        ->assertOk()
        ->assertJsonStructure(['data' => ['secret', 'otpauthUrl', 'qrCodeSvg']])
        ->json('data');

    $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => '000000'], settingsAs($session))->assertUnprocessable();
    $codes = $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => app(Google2FA::class)->getCurrentOtp($setup['secret'])], settingsAs($session))
        ->assertOk()
        ->json('data.recoveryCodes');
    expect($codes)->toHaveCount(8)
        ->and($this->user->fresh()->two_factor_confirmed_at)->not->toBeNull();

    // Once on, confirming again can't be used to read the recovery codes without the password.
    $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => app(Google2FA::class)->getCurrentOtp($setup['secret'])], settingsAs($session))
        ->assertStatus(409)->assertJsonMissingPath('data.recoveryCodes');

    $this->postJson('/api/v1/auth/two-factor/recovery-codes', ['password' => 'password'], settingsAs($session))
        ->assertOk()->assertJsonPath('data.recoveryCodes', $codes);
    $fresh = $this->postJson('/api/v1/auth/two-factor/recovery-codes/regenerate', ['password' => 'password'], settingsAs($session))
        ->assertOk()->json('data.recoveryCodes');
    expect($fresh)->not->toBe($codes);

    $this->postJson('/api/v1/auth/two-factor', ['password' => 'password'], settingsAs($session))->assertStatus(409);

    $this->postJson('/api/v1/auth/login', ['email' => 'ada@example.com', 'password' => 'password'])
        ->assertOk()->assertJsonPath('data.twoFactorRequired', true);
    app('auth')->forgetGuards();

    $this->deleteJson('/api/v1/auth/two-factor', ['password' => 'password'], settingsAs($session))->assertOk();
    expect($this->user->fresh()->two_factor_secret)->toBeNull();

    $this->travel(61)->seconds(); // past the 10-a-minute limit on password checks
    $this->postJson('/api/v1/auth/two-factor/recovery-codes', ['password' => 'password'], settingsAs($session))->assertStatus(409);
    $this->postJson('/api/v1/auth/two-factor/recovery-codes/regenerate', ['password' => 'password'], settingsAs($session))->assertStatus(409);
});

test('changing the email takes the current password, and the old address is told', function () {
    Notification::fake();
    $session = settingsSignIn($this->user);

    $this->patchJson('/api/v1/auth/profile', ['email' => 'ada.new@example.com'], settingsAs($session))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('currentPassword');
    $this->patchJson('/api/v1/auth/profile', ['email' => 'ada.new@example.com', 'currentPassword' => 'wrong'], settingsAs($session))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('currentPassword');
    expect($this->user->fresh()->email)->toBe('ada@example.com');

    // Sending the same address, or none, needs no password.
    $this->patchJson('/api/v1/auth/profile', ['email' => 'ada@example.com', 'name' => 'Ada Obi'], settingsAs($session))->assertOk();
    Notification::assertNothingSent();

    $this->patchJson('/api/v1/auth/profile', ['email' => 'ada.new@example.com', 'currentPassword' => 'password'], settingsAs($session))->assertOk();

    expect($this->user->fresh()->email)->toBe('ada.new@example.com');
    Notification::assertSentOnDemand(EmailAddressChanged::class, fn (EmailAddressChanged $notification, array $channels, object $notifiable) => $notifiable->routes['mail'] === 'ada@example.com' && $notification->newEmail === 'ada.new@example.com');
});
