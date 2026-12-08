<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;

/**
 * Turns two-factor sign-in on and off with Fortify's own actions, as the
 * web settings page does. Every step asks for the password again.
 */
class TwoFactorController extends ApiController
{
    /** Starts setup: a new secret to add to an authenticator app. Not on until confirmed. */
    public function enable(Request $request, EnableTwoFactorAuthentication $enable): JsonResponse
    {
        $this->confirmPassword($request);
        $user = $request->user();

        if ($user->two_factor_confirmed_at !== null) {
            return response()->apiError('Two-factor authentication is already on.', 409);
        }

        $enable($user, force: true);
        $user->refresh();

        return response()->apiSuccess([
            'secret' => Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            'otpauthUrl' => $user->twoFactorQrCodeUrl(),
            'qrCodeSvg' => $user->twoFactorQrCodeSvg(),
        ]);
    }

    /** Finishes setup with a code from the authenticator app, and returns the recovery codes. */
    public function confirm(Request $request, ConfirmTwoFactorAuthentication $confirm): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();

        if ($user->two_factor_confirmed_at !== null) {
            return response()->apiError('Two-factor authentication is already on.', 409);
        }

        if (empty($user->two_factor_secret)) {
            return response()->apiError('Start two-factor setup first.', 409);
        }

        $confirm($user, $validated['code']);

        return response()->apiSuccess(['recoveryCodes' => $user->fresh()->recoveryCodes()], 'Two-factor authentication is on.');
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        $this->confirmPassword($request);

        if (! $this->isOn($request)) {
            return $this->notOn();
        }

        return response()->apiSuccess(['recoveryCodes' => $request->user()->recoveryCodes()]);
    }

    /** Replaces the recovery codes; the old ones stop working. */
    public function regenerateRecoveryCodes(Request $request, GenerateNewRecoveryCodes $generate): JsonResponse
    {
        $this->confirmPassword($request);

        if (! $this->isOn($request)) {
            return $this->notOn();
        }

        $user = $request->user();
        $generate($user);

        return response()->apiSuccess(['recoveryCodes' => $user->fresh()->recoveryCodes()]);
    }

    public function disable(Request $request, DisableTwoFactorAuthentication $disable): JsonResponse
    {
        $this->confirmPassword($request);

        $disable($request->user());

        return response()->apiSuccess(message: 'Two-factor authentication is off.');
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string', 'current_password:sanctum']]);
    }

    private function isOn(Request $request): bool
    {
        return $request->user()->two_factor_confirmed_at !== null;
    }

    private function notOn(): JsonResponse
    {
        return response()->apiError('Two-factor authentication is not on.', 409);
    }
}
