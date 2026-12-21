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

/** The app's log-in PIN: set it, or change it with the current PIN or the password. */
class PinController extends Controller
{
    public function __construct(private PinLogin $pins) {}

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
