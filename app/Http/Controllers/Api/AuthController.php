<?php

namespace App\Http\Controllers\Api;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Requests\Api\Auth\RefreshRequest;
use App\Http\Requests\Api\Auth\RegisterRequest;
use App\Http\Requests\Api\Auth\TwoFactorChallengeRequest;
use App\Http\Resources\Api\UserResource;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sign-in for the mobile app: short-lived Sanctum access tokens plus a
 * rotating refresh token per device. Accounts are the same as on the web.
 */
class AuthController extends Controller
{
    /** Minutes a user has to answer the two-factor challenge after their password. */
    private const CHALLENGE_TTL_MINUTES = 5;

    public function register(RegisterRequest $request, CreateNewUser $creator): JsonResponse
    {
        $user = $creator->create([
            'name' => (string) $request->input('name'),
            'email' => (string) $request->input('email'),
            'password' => (string) $request->input('password'),
            'password_confirmation' => (string) $request->input('passwordConfirmation'),
        ]);

        // Sends the verification email, as the web sign-up does.
        event(new Registered($user));

        return response()->apiSuccess($this->tokenPayload($user, $request->validated('deviceName')), status: 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        if ($user === null || ! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => [__('auth.failed')]]);
        }

        if ($user->two_factor_confirmed_at !== null) {
            $challengeToken = Str::random(64);

            Cache::put($this->challengeKey($challengeToken), [
                'user_id' => $user->id,
                'device_name' => $request->validated('deviceName'),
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

        if ($user === null || $user->two_factor_secret === null) {
            return response()->apiError('This sign-in has expired. Please sign in again.', 401);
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
            throw ValidationException::withMessages([
                $code !== null ? 'code' : 'recoveryCode' => [__('The provided two factor authentication code was invalid.')],
            ]);
        }

        Cache::forget($key);

        return response()->apiSuccess($this->tokenPayload($user, $challenge['device_name']));
    }

    public function refresh(RefreshRequest $request): JsonResponse
    {
        $token = RefreshToken::findByPlainText($request->validated('refreshToken'));

        if ($token === null || ! $token->isActive()) {
            // A revoked token coming back means someone kept a copy: end that sign-in everywhere.
            if ($token?->revoked_at !== null) {
                $token->revokeFamily();
            }

            return response()->apiError('Invalid or expired refresh token.', 401);
        }

        $token->revoke();
        $pair = RefreshToken::issuePair($token->user, $token->device_name, $token->family_id);

        return response()->apiSuccess($this->pairPayload($pair, $token->user));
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
