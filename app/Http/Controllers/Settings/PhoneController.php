<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Auth\PhoneVerification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

        $this->phones->start($user, $validated['phone']);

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
