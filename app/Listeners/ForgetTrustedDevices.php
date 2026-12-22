<?php

namespace App\Listeners;

use App\Models\RefreshToken;
use App\Models\TrustedDevice;
use App\Models\User;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Turning two-factor on, from the app or the website, forgets the phones
 * trusted before it: a trusted phone skips the two-factor code, so each has
 * to pass one first. The phone that turned it on just did, and stays trusted.
 */
class ForgetTrustedDevices
{
    public function handle(TwoFactorAuthenticationConfirmed $event): void
    {
        /** @var User $user */
        $user = $event->user;
        $token = $user->currentAccessToken();

        TrustedDevice::forget($user, $token instanceof PersonalAccessToken ? RefreshToken::familyOf($token) : null);
    }
}
