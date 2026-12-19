<?php

namespace App\Http\Requests\Settings;

use App\Currency;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'regex:/^[\pL\pM\s\-\.\'\x{2019}]+$/u'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // A new email can reset the password, so changing it takes the current one.
            'current_password' => [
                Rule::requiredIf(fn () => Str::lower((string) $this->input('email')) !== Str::lower($this->user()->email)),
                'string',
                'current_password',
            ],
            // sometimes: existing callers (tests, any future API client) that
            // only send name/email must keep working unchanged.
            'base_currency' => ['sometimes', 'string', Rule::in(array_column(Currency::cases(), 'value'))],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'The name may only contain letters, spaces, hyphens, apostrophes, and periods.',
            'current_password.required' => 'Enter your current password to change your email address.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => strip_tags($this->name),
        ]);
    }
}
