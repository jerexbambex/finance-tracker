<?php

namespace App\Actions\Auth;

use App\Models\RefreshToken;
use App\Models\TrustedDevice;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Signs the user out of the mobile app on every device: each sign-in's
 * refresh tokens are revoked and its access tokens deleted, and no phone can
 * log in with the PIN alone any more. Called when the password changes, from
 * the app or the website, so a lost or stolen phone can't keep renewing its
 * tokens or try the PIN.
 */
class SignOutAppDevices
{
    /** @param  PersonalAccessToken|null  $keep  The access token of the device making the change, which stays signed in. */
    public function __invoke(User $user, ?PersonalAccessToken $keep = null): void
    {
        $keepFamily = $keep === null
            ? null
            : RefreshToken::where('personal_access_token_id', $keep->getKey())->value('family_id');

        RefreshToken::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->when($keepFamily, fn ($query) => $query->where('family_id', '!=', $keepFamily))
            ->get()
            ->unique('family_id')
            ->each->revokeFamily();

        $user->tokens()->when($keep, fn ($query) => $query->whereKeyNot($keep->getKey()))->delete();

        TrustedDevice::where('user_id', $user->id)
            ->when($keepFamily, fn ($query) => $query->where(fn ($query) => $query->whereNull('family_id')->orWhere('family_id', '!=', $keepFamily)))
            ->delete();
    }
}
