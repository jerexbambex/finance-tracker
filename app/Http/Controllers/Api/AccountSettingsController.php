<?php

namespace App\Http\Controllers\Api;

use App\Actions\Fortify\PasswordValidationRules;
use App\Currency;
use App\Http\Resources\Api\UserResource;
use App\Models\RefreshToken;
use App\Models\User;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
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
            'baseCurrency' => ['sometimes', 'required', Rule::enum(Currency::class)],
            'timezone' => ['sometimes', 'required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
        ], ['name.regex' => 'The name may only contain letters, spaces, hyphens, apostrophes, and periods.']);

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
    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'currentPassword' => ['required', 'string', 'current_password:sanctum'],
            'password' => [...array_filter($this->passwordRules(), fn ($rule) => $rule !== 'confirmed'), 'confirmed:passwordConfirmation'],
        ]);

        $user = $request->user();
        $user->update(['password' => $validated['password']]);
        $this->signOutOtherDevices($user, $request);

        return response()->apiSuccess(message: 'Password changed. Other devices have been signed out.');
    }

    /** Sends a password reset link. The answer is the same whether or not the address has an account. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink(['email' => $validated['email']]);

        return response()->apiSuccess(message: 'If that address has an account, a reset link is on its way.');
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

    private function signOutOtherDevices(User $user, Request $request): void
    {
        $current = $this->currentFamily($request);

        RefreshToken::where('user_id', $user->id)
            ->when($current, fn ($query) => $query->where('family_id', '!=', $current))
            ->get()
            ->unique('family_id')
            ->each->revokeFamily();

        $keep = $user->currentAccessToken() instanceof PersonalAccessToken ? $user->currentAccessToken()->getKey() : null;
        $user->tokens()->when($keep, fn ($query) => $query->whereKeyNot($keep))->delete();
    }

    private function currentFamily(Request $request): ?string
    {
        $token = $request->user()->currentAccessToken();

        return $token instanceof PersonalAccessToken
            ? RefreshToken::where('personal_access_token_id', $token->getKey())->value('family_id')
            : null;
    }
}
