<?php

namespace App\Services\Auth;

use App\Http\Resources\Api\UserResource;
use App\Models\RefreshToken;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

/**
 * The end of every app log-in: the two-factor challenge when the account has
 * it on, then an access/refresh pair, and a token for the phone when it is to
 * log in with the PIN from now on.
 */
class AppSignIn
{
    /** Minutes a user has to answer the two-factor challenge. */
    public const CHALLENGE_TTL_MINUTES = 5;

    /**
     * Signs in, or asks for the two-factor code first. A phone the account
     * already trusts ($device) skips two-factor: it was trusted after one, as
     * turning two-factor on forgets the phones trusted before.
     *
     * @return array<string, mixed>
     */
    public function finish(User $user, ?string $deviceName, bool $trustDevice = false, ?TrustedDevice $device = null): array
    {
        if ($device === null && $user->two_factor_confirmed_at !== null) {
            $challengeToken = Str::random(64);

            Cache::put(self::challengeKey($challengeToken), [
                'user_id' => $user->id,
                'device_name' => $deviceName,
                'trust_device' => $trustDevice,
                'expires_at' => now()->addMinutes(self::CHALLENGE_TTL_MINUTES)->getTimestamp(),
            ], now()->addMinutes(self::CHALLENGE_TTL_MINUTES));

            return [
                'twoFactorRequired' => true,
                'challengeToken' => $challengeToken,
                'expiresIn' => self::CHALLENGE_TTL_MINUTES * 60,
            ];
        }

        return $this->tokens($user, $deviceName, $trustDevice, $device);
    }

    /**
     * Issues the pair. With $trustDevice the answer also has a deviceToken,
     * which the phone keeps to log in with the PIN.
     *
     * @return array<string, mixed>
     */
    public function tokens(User $user, ?string $deviceName, bool $trustDevice = false, ?TrustedDevice $device = null): array
    {
        event(new Login('sanctum', $user, false));

        $pair = RefreshToken::issuePair($user, $deviceName);
        $payload = self::payload($pair, $user);

        if ($device === null && ! $trustDevice) {
            return $payload;
        }

        $familyId = RefreshToken::familyOf($pair['access']->accessToken);

        if ($device !== null) {
            $device->forceFill([
                'family_id' => $familyId,
                'name' => $deviceName ?? $device->name,
                'last_used_at' => now(),
            ])->save();

            return $payload;
        }

        return [...$payload, 'deviceToken' => TrustedDevice::issue($user, $deviceName, $familyId)];
    }

    /**
     * @param  array{access: NewAccessToken, refresh: string}  $pair
     * @return array<string, mixed>
     */
    public static function payload(array $pair, User $user): array
    {
        return [
            'accessToken' => $pair['access']->plainTextToken,
            'refreshToken' => $pair['refresh'],
            'tokenType' => 'Bearer',
            'expiresIn' => (int) config('sanctum.expiration') * 60,
            'user' => UserResource::make($user)->resolve(request()),
        ];
    }

    public static function challengeKey(string $challengeToken): string
    {
        return 'api-2fa-challenge:'.hash('sha256', $challengeToken);
    }
}
