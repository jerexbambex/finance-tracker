<?php

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;

class TwoFactorChallengeRequest extends FormRequest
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
            'challengeToken' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'required_without:recoveryCode', 'string', 'max:10'],
            'recoveryCode' => ['nullable', 'required_without:code', 'string', 'max:100'],
        ];
    }
}
