<?php

namespace App\Http\Controllers\Settings;

use App\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Services\Auth\PhoneVerification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request, PhoneVerification $phones): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'phone' => [
                'number' => $request->user()->phone,
                // Texted a code that hasn't come back yet.
                'pending' => $phones->pending($request->user()),
                // Texts go only to accounts with a verified email.
                'canAdd' => $phones->available() && $request->user()->hasVerifiedEmail(),
            ],
            'currencies' => collect(Currency::cases())->map(fn ($c) => [
                'value' => $c->value,
                'label' => $c->label(),
            ]),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->safe()->except('current_password'));

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        // Saving a currency here is a deliberate choice, so it completes that onboarding step.
        if ($request->has('base_currency')) {
            $request->user()->onboarding = array_merge(
                $request->user()->onboarding ?? [],
                ['currency_confirmed_at' => now()->toIso8601String()],
            );
        }

        $request->user()->save();

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
