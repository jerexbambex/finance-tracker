<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

test('signing in with email and password returns a token pair', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonStructure(['success', 'data' => ['accessToken', 'refreshToken', 'tokenType', 'expiresIn', 'user' => ['id', 'email', 'plan']]])
        ->assertJsonPath('data.expiresIn', 15 * 60);
});

test('a wrong password is refused', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect($user->tokens()->count())->toBe(0);
});

test('sign-in attempts are rate limited', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertTooManyRequests()
        ->assertJsonPath('success', false)
        ->assertHeader('Retry-After');
});

describe('two-factor accounts', function () {
    beforeEach(function () {
        $this->secret = app(Google2FA::class)->generateSecretKey();
        $this->user = User::factory()->create([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($this->secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['recovery-one', 'recovery-two'])),
            'two_factor_confirmed_at' => now(),
        ]);
    });

    function apiTwoFactorChallenge(): string
    {
        return test()->postJson('/api/v1/auth/login', ['email' => test()->user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.twoFactorRequired', true)
            ->assertJsonMissingPath('data.accessToken')
            ->json('data.challengeToken');
    }

    test('the password alone gives no tokens', function () {
        apiTwoFactorChallenge();

        expect($this->user->tokens()->count())->toBe(0);
    });

    test('a valid code completes the sign-in', function () {
        $this->postJson('/api/v1/auth/two-factor-challenge', [
            'challengeToken' => apiTwoFactorChallenge(),
            'code' => app(Google2FA::class)->getCurrentOtp($this->secret),
        ])
            ->assertOk()
            ->assertJsonPath('data.user.id', $this->user->id)
            ->assertJsonPath('data.user.twoFactorEnabled', true);
    });

    test('a wrong code is refused and the challenge can be retried', function () {
        $token = apiTwoFactorChallenge();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => $token, 'code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->postJson('/api/v1/auth/two-factor-challenge', [
            'challengeToken' => $token,
            'code' => app(Google2FA::class)->getCurrentOtp($this->secret),
        ])->assertOk();
    });

    test('a recovery code works once', function () {
        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => apiTwoFactorChallenge(), 'recoveryCode' => 'recovery-one'])
            ->assertOk();

        expect($this->user->fresh()->recoveryCodes())->not->toContain('recovery-one');

        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => apiTwoFactorChallenge(), 'recoveryCode' => 'recovery-one'])
            ->assertUnprocessable();
    });

    test('a used or unknown challenge token is refused', function () {
        $token = apiTwoFactorChallenge();
        $code = app(Google2FA::class)->getCurrentOtp($this->secret);

        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => $token, 'recoveryCode' => 'recovery-two'])->assertOk();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => $token, 'code' => $code])
            ->assertUnauthorized();
        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => 'made-up', 'code' => $code])
            ->assertUnauthorized();
    });
    test('a challenge is thrown away after 5 wrong codes', function () {
        $token = apiTwoFactorChallenge();

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => $token, 'code' => '000000'])
                ->assertUnprocessable();
        }

        $this->travel(61)->seconds(); // past the per-token request limit

        $this->postJson('/api/v1/auth/two-factor-challenge', [
            'challengeToken' => $token,
            'code' => app(Google2FA::class)->getCurrentOtp($this->secret),
        ])->assertUnauthorized();
    });

    test('wrong codes are limited per account, whichever challenge they come through', function () {
        foreach (range(1, 2) as $challenge) {
            $token = apiTwoFactorChallenge();

            foreach (range(1, 5) as $attempt) {
                $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => $token, 'recoveryCode' => 'guess'])
                    ->assertUnprocessable();
            }
        }

        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => apiTwoFactorChallenge(), 'recoveryCode' => 'recovery-one'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');

        expect($this->user->tokens()->count())->toBe(0)
            ->and($this->user->fresh()->recoveryCodes())->toContain('recovery-one');
    });

    test('a challenge is checked one request at a time per account', function () {
        Sleep::fake(syncWithCarbon: true);
        $token = apiTwoFactorChallenge();
        $inFlight = Cache::lock('api-2fa-lock:'.$this->user->id, 10);
        $inFlight->get();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => $token, 'recoveryCode' => 'recovery-one'])
            ->assertTooManyRequests();

        $inFlight->forceRelease();
        $this->postJson('/api/v1/auth/two-factor-challenge', ['challengeToken' => $token, 'recoveryCode' => 'recovery-one'])
            ->assertOk();
    });
});

test('a changing X-Forwarded-For does not get round the API login limit', function () {
    $user = User::factory()->create();
    $attempt = fn (string $ip) => $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password', 'deviceName' => 'phone'], ['X-Forwarded-For' => $ip]);

    foreach (range(1, 10) as $i) {
        $attempt("203.0.113.{$i}")->assertUnprocessable();
    }

    $attempt('203.0.113.99')->assertTooManyRequests();
});
