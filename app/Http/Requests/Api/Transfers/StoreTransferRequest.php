<?php

namespace App\Http\Requests\Api\Transfers;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransferRequest extends FormRequest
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
        $owned = Rule::exists('accounts', 'id')->where('user_id', $this->user()->id);

        return [
            'fromAccountId' => ['required', 'uuid', $owned, 'different:toAccountId'],
            'toAccountId' => ['required', 'uuid', $owned],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
            'date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
