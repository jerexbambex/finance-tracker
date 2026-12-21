<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Notifications\PinChanged;
use App\Services\Auth\PinLogin;
use App\Support\Pins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The app's log-in PIN: set it, change it with the current PIN or the password, or check it. */
class PinController extends Controller
{
    public function __construct(private PinLogin $pins) {}

    /**
     * Checks the PIN without changing anything, for the app to confirm it
     * before keeping it behind Face ID. A wrong one counts toward the lock.
     */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'string', 'digits:6']]);

        $this->pins->checkPin($request->user(), $data['pin']);

        return response()->apiSuccess(['verified' => true]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $changing = $user->pin !== null;

        $data = $request->validate([
            'pin' => Pins::rules(),
            'currentPin' => [Rule::requiredIf($changing && ! $request->filled('currentPassword')), 'nullable', 'string', 'digits:6'],
            'currentPassword' => ['nullable', 'string', 'current_password:sanctum'],
        ]);

        // The password also sets a new PIN over a locked or forgotten one.
        if ($changing && blank($data['currentPassword'] ?? null)) {
            $this->pins->checkPin($user, $data['currentPin'], 'currentPin');
        }

        $this->pins->setPin($user, $data['pin']);
        if ($changing) {
            $user->notify(new PinChanged($user->name));
        }

        return response()->apiSuccess(
            UserResource::make($user->fresh())->resolve($request),
            $changing ? 'Your PIN is changed.' : 'Your PIN is set. Use it to log in.',
        );
    }
}
