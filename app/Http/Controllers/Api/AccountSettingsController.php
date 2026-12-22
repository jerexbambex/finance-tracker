<?php

namespace App\Http\Controllers\Api;

use App\Actions\Auth\SignOutAppDevices;
use App\Actions\Fortify\PasswordValidationRules;
use App\Currency;
use App\Http\Resources\Api\UserResource;
use App\Models\RefreshToken;
use App\Models\TrustedDevice;
use App\Models\User;
use DateTimeZone;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The signed-in user's own account: profile, password, devices, and
 * deleting the account. None of it needs a verified email, so a user who
 * mistyped their address can fix it from the app.
 */
class AccountSettingsController extends ApiController
{
    use PasswordValidationRules;

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->merge(array_filter(['name' => is_string($request->input('name')) ? strip_tags($request->input('name')) : null]));

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255', 'regex:/^[\pL\pM\s\-\.\'\x{2019}]+$/u'],
            'email' => ['sometimes', 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            // A new email can reset the password, so changing it takes the current one.
            'currentPassword' => [Rule::requiredIf(fn () => $request->filled('email') && Str::lower((string) $request->input('email')) !== Str::lower($user->email)), 'string', 'current_password:sanctum'],
            'baseCurrency' => ['sometimes', 'required', Rule::enum(Currency::class)],
            'timezone' => ['sometimes', 'required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
        ], [
            'name.regex' => 'The name may only contain letters, spaces, hyphens, apostrophes, and periods.',
            'currentPassword.required' => 'Enter your current password to change your email address.',
        ]);

        $user->fill(array_filter([
            'name' => $validated['name'] ?? null,
            'email' => $validated['email'] ?? null,
            'base_currency' => $validated['baseCurrency'] ?? null,
            'timezone' => $validated['timezone'] ?? null,
        ]));

        $emailChanged = $user->isDirty('email');
        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        // Choosing a currency is a deliberate choice, so it completes that onboarding step.
        if (isset($validated['baseCurrency'])) {
            $user->onboarding = [...($user->onboarding ?? []), 'currency_confirmed_at' => now()->toIso8601String()];
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return response()->apiSuccess(
            UserResource::make($user)->resolve($request),
            $emailChanged ? 'Check your inbox to verify your new email address.' : null,
        );
    }

    /** Changes the password and signs out every other device. */
    public function updatePassword(Request $request, SignOutAppDevices $signOut): JsonResponse
    {
        $validated = $request->validate([
            'currentPassword' => ['required', 'string', 'current_password:sanctum'],
            'password' => [...array_filter($this->passwordRules(), fn ($rule) => $rule !== 'confirmed'), 'confirmed:passwordConfirmation'],
        ]);

        $user = $request->user();
        $user->update(['password' => $validated['password']]);
        $current = $user->currentAccessToken();
        $signOut($user, $current instanceof PersonalAccessToken ? $current : null);

        return response()->apiSuccess(message: 'Password changed. Other devices have been signed out.');
    }

    /** Sends a password reset link. The answer is the same whether or not the address has an account. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink(['email' => $validated['email']]);

        return response()->apiSuccess(message: 'If that address has an account, a reset link is on its way.');
    }

    /**
     * Sets a new password with the token from the reset email, as the website's
     * reset page does, so the app can finish a reset without a browser. Through
     * ResetUserPassword, which signs the app out on every device.
     */
    public function resetPassword(Request $request, ResetsUserPasswords $reset): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => [...array_filter($this->passwordRules(), fn ($rule) => $rule !== 'confirmed'), 'confirmed:passwordConfirmation'],
        ]);

        $status = Password::broker(config('fortify.passwords'))->reset(
            [
                'email' => Str::lower($validated['email']),
                'token' => $validated['token'],
                'password' => $validated['password'],
            ],
            function (User $user) use ($reset, $validated) {
                $reset->reset($user, ['password' => $validated['password'], 'password_confirmation' => $validated['password']]);

                // As Fortify's CompletePasswordReset: end "remember me" logins on the web too.
                $user->setRememberToken(Str::random(60));
                $user->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // Same answer for an unknown address and a bad token, so it can't be used to find accounts.
            throw ValidationException::withMessages(['token' => [__('This password reset link is invalid or has expired.')]]);
        }

        return response()->apiSuccess(message: 'Your password has been reset. Sign in with your new password.');
    }

    /** Each device signed in to the app: one per sign-in, kept alive by its refresh token. */
    public function devices(Request $request): JsonResponse
    {
        $current = $this->currentFamily($request);

        $devices = RefreshToken::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('created_at')
            ->get()
            ->unique('family_id')
            ->map(fn (RefreshToken $token) => [
                'id' => $token->family_id,
                'name' => $token->device_name,
                'signedInAt' => RefreshToken::where('family_id', $token->family_id)->min('created_at'),
                'lastActiveAt' => $token->created_at?->toIso8601String(),
                'current' => $token->family_id === $current,
            ])
            ->map(fn (array $device) => [...$device, 'signedInAt' => $device['signedInAt'] ? now()->parse($device['signedInAt'])->toIso8601String() : null])
            ->values();

        return response()->apiSuccess($devices);
    }

    /** Signs a device out. */
    public function revokeDevice(Request $request, string $device): JsonResponse
    {
        $token = RefreshToken::where('user_id', $request->user()->id)->where('family_id', $device)->firstOrFail();
        $token->revokeFamily();

        // A phone signed out from elsewhere can't log back in with the PIN alone.
        TrustedDevice::where('user_id', $request->user()->id)->where('family_id', $device)->delete();

        return response()->apiSuccess(message: 'Device signed out.');
    }

    /** Deletes the account and everything in it. */
    public function destroy(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password:sanctum']]);

        $user = $request->user();

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->delete();
        });

        return response()->apiSuccess(message: 'Your account has been deleted.');
    }

    private function currentFamily(Request $request): ?string
    {
        $token = $request->user()->currentAccessToken();

        return $token instanceof PersonalAccessToken
            ? RefreshToken::where('personal_access_token_id', $token->getKey())->value('family_id')
            : null;
    }
}
