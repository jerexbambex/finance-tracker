<?php

namespace App\Http\Resources\Api;

use App\Models\User;
use App\Services\Auth\PhoneVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $plan = $this->plan();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'emailVerified' => $this->hasVerifiedEmail(),
            // Verified, in E.164; logs in like the email. Null until one is added.
            'phone' => $this->phone,
            // Whether a number can be added: the server can text the code, and
            // the email is verified (texts cost money, so only verified accounts get them).
            'canAddPhone' => app(PhoneVerification::class)->available() && $this->hasVerifiedEmail(),
            // Whether the app's log-in PIN is set (see PinLogin).
            'hasPin' => $this->pin !== null,
            'twoFactorEnabled' => $this->two_factor_confirmed_at !== null,
            'baseCurrency' => $this->base_currency,
            'timezone' => $this->timezone,
            'plan' => [
                'name' => $plan->name,
                'slug' => $plan->slug,
            ],
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
