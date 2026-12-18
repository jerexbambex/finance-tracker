<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Auth\PhoneVerification;
use App\Services\Sms\SmsNotSent;
use App\Support\PhoneNumbers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The profile page's phone number: the website's side of Api\PhoneController. */
class PhoneController extends Controller
{
    public function __construct(private PhoneVerification $phones) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'current_password' => [Rule::requiredIf($user->phone !== null), 'nullable', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Enter your current password to change your phone number.',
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
            throw ValidationException::withMessages(['phone' => [$this->phones->available()
                ? "We couldn't send a text to this number. Try again in a few minutes."
                : "Phone numbers can't be added right now."]]);
        }

        return back()->with('status', 'phone-code-sent');
    }

    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $this->phones->verify($request->user(), $validated['code']);

        return back()->with('status', 'phone-added');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Enter your current password to remove your phone number.',
        ]);

        $this->phones->remove($request->user());

        return back()->with('status', 'phone-removed');
    }
}
