<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Services\Auth\PhoneVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The account's phone number, a second way to log in. Adding one texts a
 * code to it; the number is the account's once the code comes back.
 */
class PhoneController extends Controller
{
    public function __construct(private PhoneVerification $phones) {}

    /** Texts a code to the number; send it to verify() to add the number. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            // Swapping the number that logs in takes the password, as changing the email does.
            'currentPassword' => [Rule::requiredIf($user->phone !== null), 'nullable', 'string', 'current_password:sanctum'],
        ], [
            'currentPassword.required' => 'Enter your current password to change your phone number.',
        ]);

        $phone = $this->phones->start($user, $validated['phone']);

        return response()->apiSuccess(
            ['phone' => $phone, 'expiresIn' => PhoneVerification::CODE_TTL_MINUTES * 60],
            'We sent a 6-digit code to '.$phone.'.',
        );
    }

    /** Checks the texted code; when it's right the number is the account's. */
    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $this->phones->verify($request->user(), $validated['code']);

        return response()->apiSuccess(
            UserResource::make($request->user()->refresh())->resolve($request),
            'Phone number added. You can use it to log in.',
        );
    }

    public function destroy(Request $request): JsonResponse
    {
        // As the other endpoints that confirm with the password (two-factor, deleting the account).
        $request->validate([
            'password' => ['required', 'string', 'current_password:sanctum'],
        ], [
            'password.required' => 'Enter your password to remove your phone number.',
        ]);

        $this->phones->remove($request->user());

        return response()->apiSuccess(
            UserResource::make($request->user())->resolve($request),
            'Phone number removed.',
        );
    }
}
