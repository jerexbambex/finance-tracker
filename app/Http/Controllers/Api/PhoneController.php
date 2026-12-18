<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Services\Auth\PhoneVerification;
use App\Services\Sms\SmsNotSent;
use App\Support\PhoneNumbers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

        $phone = PhoneNumbers::normalize($validated['phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => ['Enter a valid mobile number, such as 0803 123 4567.']]);
        }
        if ($phone === $user->phone) {
            throw ValidationException::withMessages(['phone' => ['This number is already on your account.']]);
        }
        if (! PhoneNumbers::canText($phone)) {
            throw ValidationException::withMessages(['phone' => [PhoneNumbers::textedCountries() === ['NG']
                ? 'We can only text Nigerian numbers for now.'
                : "We can't text numbers in that country yet."]]);
        }
        try {
            $this->phones->send($user, $phone);
        } catch (SmsNotSent) {
            // On the field, as every other reason the number can't be added yet.
            throw ValidationException::withMessages(['phone' => [$this->phones->available()
                ? "We couldn't send a text to this number. Try again in a few minutes."
                : "Phone numbers can't be added right now."]]);
        }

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
