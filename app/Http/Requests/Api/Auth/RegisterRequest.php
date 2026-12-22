<?php

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Only the device name is checked here; name, email and password go through
 * the web sign-up's own rules in App\Actions\Fortify\CreateNewUser.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'deviceName' => ['nullable', 'string', 'max:120'],
            // Keep this phone for logging in with the PIN: the answer has a deviceToken.
            'trustDevice' => ['nullable', 'boolean'],
        ];
    }
}
