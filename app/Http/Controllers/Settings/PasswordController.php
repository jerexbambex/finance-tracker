<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\SignOutAppDevices;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    /**
     * Show the user's password settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/password');
    }

    /**
     * Update the user's password, and sign the mobile app out everywhere.
     */
    public function update(PasswordUpdateRequest $request, SignOutAppDevices $signOut): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);

        // A new password signs the mobile app out on every device.
        $signOut($request->user());

        return back();
    }
}
