<?php

namespace App\Http\Controllers\Api;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Requests\Api\Auth\RefreshRequest;
use App\Http\Requests\Api\Auth\RegisterRequest;
use App\Http\Requests\Api\Auth\TwoFactorChallengeRequest;
use App\Http\Requests\Api\Auth\VerifyEmailRequest;
use App\Http\Resources\Api\UserResource;
use App\Models\RefreshToken;
use App\Models\User;
use App\Support\PhoneNumbers;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Sign-in for the mobile app: short-lived Sanctum access tokens plus a
 * rotating refresh token per device. Accounts are the same as on the web.
 */
class AuthController extends Controller
{
    /** Minutes a user has to answer the two-factor challenge after their password. */
    private const CHALLENGE_TTL_MINUTES = 5;

    /** Wrong codes one challenge takes before it is thrown away. */
    private const MAX_CODE_FAILURES_PER_CHALLENGE = 5;

    /** Seconds after a refresh in which the same token coming back is taken as the app's own double refresh. */
    private const REFRESH_GRACE_SECONDS = 10;

    /** Wrong codes one account takes in an hour, across all its challenges. */
    private const MAX_CODE_FAILURES_PER_HOUR = 10;

    public function register(RegisterRequest $request, CreateNewUser $creator): JsonResponse
    {
        $user = $creator->create([
            'name' => (string) $request->input('name'),
            // As the web sign-up does (fortify.lowercase_usernames), so lookups by email always match.
            'email' => Str::lower((string) $request->input('email')),
            'password' => (string) $request->input('password'),
            'password_confirmation' => (string) $request->input('passwordConfirmation'),
        ]);

        // Sends the verification email, as the web sign-up does.
        event(new Registered($user));

        return response()->apiSuccess($this->tokenPayload($user, $request->validated('deviceName')), status: 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $byEmail = filled($request->validated('email'));
        $field = $byEmail ? 'email' : 'phone';
        $phone = $byEmail ? null : PhoneNumbers::normalize($request->validated('phone'));
        if (! $byEmail && $phone === null) {
            throw ValidationException::withMessages(['phone' => ['Enter a valid phone number, such as 0803 123 4567.']]);
        }

        // Takes as long whether or not the account exists, so the timing doesn't
        // tell which emails and numbers have one (the website's log-in does the same).
        $user = (new Timebox)->call(function (Timebox $timebox) use ($request, $byEmail, $phone) {
            $user = $byEmail
                ? User::where('email', Str::lower($request->validated('email')))->first()
                : User::where('phone', $phone)->first();

            if ($user !== null && Hash::check($request->validated('password'), $user->password)) {
                $timebox->returnEarly();

                return $user;
            }

            return null;
        }, (int) config('auth.timebox_duration', 200000));

        if ($user === null) {
            throw ValidationException::withMessages([$field => [__('auth.failed')]]);
        }

        if ($user->two_factor_confirmed_at !== null) {
            $challengeToken = Str::random(64);

            Cache::put($this->challengeKey($challengeToken), [
                'user_id' => $user->id,
                'device_name' => $request->validated('deviceName'),
                'expires_at' => now()->addMinutes(self::CHALLENGE_TTL_MINUTES)->getTimestamp(),
            ], now()->addMinutes(self::CHALLENGE_TTL_MINUTES));

            return response()->apiSuccess([
                'twoFactorRequired' => true,
                'challengeToken' => $challengeToken,
                'expiresIn' => self::CHALLENGE_TTL_MINUTES * 60,
            ]);
        }

        return response()->apiSuccess($this->tokenPayload($user, $request->validated('deviceName')));
    }

    public function twoFactorChallenge(TwoFactorChallengeRequest $request, TwoFactorAuthenticationProvider $provider): JsonResponse
    {
        $key = $this->challengeKey($request->validated('challengeToken'));
        $challenge = Cache::get($key);
        $user = $challenge === null ? null : User::find($challenge['user_id']);

        if ($user === null) {
            return $this->challengeExpired();
        }

        // Wrong codes count against the account, not just the token or IP, so signing in
        // again from other addresses can't buy more guesses at the 6-digit code.
        $limiterKey = 'api-2fa-user:'.$user->id;

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_CODE_FAILURES_PER_HOUR)) {
            return response()->apiError('Too many wrong codes. Please try again later.', 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($limiterKey));
        }

        // One check at a time per account, so the same challenge token or recovery code
        // sent twice at once can't sign in twice.
        try {
            return Cache::lock('api-2fa-lock:'.$user->id, 10)->block(5, function () use ($request, $provider, $key, $user, $limiterKey) {
                $challenge = Cache::get($key);
                $user->refresh();

                if ($challenge === null || $user->two_factor_secret === null) {
                    return $this->challengeExpired();
                }

                $code = $request->validated('code');
                $recoveryCode = $request->validated('recoveryCode');

                if ($code !== null) {
                    $valid = $provider->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code);
                } else {
                    $valid = collect($user->recoveryCodes())->contains(fn (string $stored) => hash_equals($stored, $recoveryCode));

                    if ($valid) {
                        $user->replaceRecoveryCode($recoveryCode);
                    }
                }

                if (! $valid) {
                    RateLimiter::hit($limiterKey, 3600);

                    // A challenge only takes so many wrong codes; after that, sign in again.
                    $challenge['failures'] = ($challenge['failures'] ?? 0) + 1;

                    if ($challenge['failures'] >= self::MAX_CODE_FAILURES_PER_CHALLENGE) {
                        Cache::forget($key);
                    } else {
                        Cache::put($key, $challenge, now()->addSeconds(max(1, ($challenge['expires_at'] ?? 0) - now()->getTimestamp())));
                    }

                    throw ValidationException::withMessages([
                        $code !== null ? 'code' : 'recoveryCode' => [__('The provided two factor authentication code was invalid.')],
                    ]);
                }

                Cache::forget($key);
                RateLimiter::clear($limiterKey);

                return response()->apiSuccess($this->tokenPayload($user, $challenge['device_name']));
            });
        } catch (LockTimeoutException) {
            return response()->apiError('Another sign-in is in progress. Please try again.', 429)->header('Retry-After', '5');
        }
    }

    private function challengeExpired(): JsonResponse
    {
        return response()->apiError('This sign-in has expired. Please sign in again.', 401);
    }

    public function refresh(RefreshRequest $request): JsonResponse
    {
        $token = RefreshToken::findByPlainText($request->validated('refreshToken'));

        if ($token === null) {
            return $this->refreshRefused();
        }

        // Claim and issue in one transaction: a request racing this one waits on the
        // token's row until the new pair is saved, so revoking the family catches it.
        $pair = DB::transaction(fn () => $token->claim()
            ? RefreshToken::issuePair($token->user, $token->device_name, $token->family_id)
            : null);

        if ($pair === null) {
            $revokedAt = $token->fresh()?->revoked_at;

            // Renewed a moment ago, and the sign-in is still live: most likely the app
            // refreshing twice at once. Don't end it; the other request has the new pair.
            // (A token revoked by signing out leaves nothing live in its family.)
            $justRenewed = $revokedAt !== null
                && $revokedAt->gt(now()->subSeconds(self::REFRESH_GRACE_SECONDS))
                && RefreshToken::where('family_id', $token->family_id)->whereNull('revoked_at')->where('expires_at', '>', now())->exists();

            if ($justRenewed) {
                return response()->apiError('This refresh token was just used. Use the pair that refresh returned.', 409);
            }

            // Used earlier means someone kept a copy: end that sign-in everywhere.
            // An expired one is simply refused.
            if ($revokedAt !== null) {
                $token->revokeFamily();
            }

            return $this->refreshRefused();
        }

        return response()->apiSuccess($this->pairPayload($pair, $token->user));
    }

    private function refreshRefused(): JsonResponse
    {
        return response()->apiError('Invalid or expired refresh token.', 401);
    }

    /** Signs out this device only. */
    public function logout(Request $request): JsonResponse
    {
        $accessToken = $request->user()->currentAccessToken();

        if ($accessToken instanceof PersonalAccessToken) {
            RefreshToken::where('personal_access_token_id', $accessToken->getKey())->first()?->revokeFamily();
            $accessToken->delete();
        }

        return response()->apiSuccess(message: 'Signed out.');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->apiSuccess(UserResource::make($request->user())->resolve($request));
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->apiSuccess(message: 'Your email address is already verified.');
        }

        $user->sendEmailVerificationNotification();

        return response()->apiSuccess(message: 'A new verification link has been sent to your email address.');
    }

    /**
     * Verifies the email with the link from the verification email, which the
     * app opens instead of the website. The website's checks, on the link as
     * it was sent: a valid, unexpired signature, for the signed-in user's
     * current email address.
     */
    public function verifyEmail(VerifyEmailRequest $request): JsonResponse
    {
        $user = $request->user();
        $link = Request::create($request->validated('url'));

        try {
            $route = app('router')->getRoutes()->match($link);
        } catch (HttpException) {
            $route = null;
        }

        if ($route?->getName() !== 'verification.verify' || ! URL::hasValidSignature($link)) {
            throw ValidationException::withMessages([
                'url' => 'This link has expired or isn\'t valid. Ask for a new one.',
            ]);
        }

        // SHA-1 is Laravel's verification link format, not a security check:
        // the signature above is what makes the link trustworthy.
        if (! hash_equals((string) $user->getKey(), (string) $route->parameter('id'))
            || ! hash_equals(sha1($user->getEmailForVerification()), (string) $route->parameter('hash'))) { // NOSONAR
            throw ValidationException::withMessages([
                'url' => 'This link is for a different account or email address.',
            ]);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return response()->apiSuccess(
            UserResource::make($user)->resolve($request),
            'Your email address is verified.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenPayload(User $user, ?string $deviceName): array
    {
        event(new Login('sanctum', $user, false));

        return $this->pairPayload(RefreshToken::issuePair($user, $deviceName), $user);
    }

    /**
     * @param  array{access: NewAccessToken, refresh: string}  $pair
     * @return array<string, mixed>
     */
    private function pairPayload(array $pair, User $user): array
    {
        return [
            'accessToken' => $pair['access']->plainTextToken,
            'refreshToken' => $pair['refresh'],
            'tokenType' => 'Bearer',
            'expiresIn' => (int) config('sanctum.expiration') * 60,
            'user' => UserResource::make($user)->resolve(request()),
        ];
    }

    private function challengeKey(string $challengeToken): string
    {
        return 'api-2fa-challenge:'.hash('sha256', $challengeToken);
    }
}
