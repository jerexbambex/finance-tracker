<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TrustedDevice;
use App\Services\Auth\AppSignIn;
use App\Services\Auth\PinLogin;
use App\Support\PhoneNumbers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Logging in to the app with the 6-digit PIN: start says what the phone
 * needs, code checks the code a new phone was sent, and pin logs in. See
 * PinLogin for the rules.
 */
class PinLoginController extends Controller
{
    public function __construct(private PinLogin $pins, private AppSignIn $signIn) {}

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required_without:phone', 'nullable', 'string', 'email', 'max:255'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:32'],
            'deviceToken' => ['nullable', 'string', 'max:255'],
        ]);

        $email = $data['email'] ?? null;
        $phone = $data['phone'] ?? null;
        if (blank($email) && PhoneNumbers::normalize($phone) === null) {
            throw ValidationException::withMessages(['phone' => ['Enter a valid phone number, such as 0803 123 4567.']]);
        }

        return response()->apiSuccess($this->pins->start($email, $phone, $data['deviceToken'] ?? null));
    }

    public function code(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challengeToken' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $this->pins->verifyCode($data['challengeToken'], $data['code']);

        return response()->apiSuccess(['verified' => true]);
    }

    public function pin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pin' => ['required', 'string', 'digits:6'],
            'challengeToken' => ['required_without:deviceToken', 'nullable', 'string', 'max:255'],
            'deviceToken' => ['required_without:challengeToken', 'nullable', 'string', 'max:255'],
            'email' => ['required_without_all:phone,challengeToken', 'nullable', 'string', 'email', 'max:255'],
            'phone' => ['required_without_all:email,challengeToken', 'nullable', 'string', 'max:32'],
            'deviceName' => ['nullable', 'string', 'max:120'],
        ]);
        $deviceName = $data['deviceName'] ?? null;

        // A new phone, after its code: logging in trusts it.
        if (filled($data['challengeToken'] ?? null)) {
            $user = $this->pins->verifiedUser($data['challengeToken']);
            if ($user === null) {
                return response()->apiError('This log-in has expired. Please start again.', 401);
            }

            $this->pins->checkPin($user, $data['pin']);
            $this->pins->forgetChallenge($data['challengeToken']);

            return response()->apiSuccess($this->signIn->finish($user, $deviceName, trustDevice: true));
        }

        // A phone the account trusts.
        $user = $this->pins->findUser($data['email'] ?? null, $data['phone'] ?? null);
        $device = $user === null ? null : TrustedDevice::findFor($user, $data['deviceToken']);
        if ($device === null) {
            throw ValidationException::withMessages(['deviceToken' => ['This phone needs a code before the PIN. Please start again.']]);
        }

        $this->pins->checkPin($user, $data['pin']);

        return response()->apiSuccess($this->signIn->finish($user, $deviceName, device: $device));
    }
}
