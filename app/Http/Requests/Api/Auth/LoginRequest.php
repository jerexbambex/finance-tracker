<?php

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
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
            // The account's email or its phone number (any common form, such as 0803 123 4567).
            'email' => ['required_without:phone', 'nullable', 'string', 'email', 'max:255'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:32'],
            'password' => ['required', 'string'],
            'deviceName' => ['nullable', 'string', 'max:120'],
            // Keep this phone for logging in with the PIN: the answer has a deviceToken.
            'trustDevice' => ['nullable', 'boolean'],
        ];
    }
}
