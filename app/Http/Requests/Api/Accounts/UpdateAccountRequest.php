<?php

namespace App\Http\Requests\Api\Accounts;

use App\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The balance is not editable: it follows the transactions. Fields left out
 * keep their value.
 */
class UpdateAccountRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', 'string', Rule::in(StoreAccountRequest::TYPES)],
            'currency' => ['sometimes', 'required', 'string', Rule::enum(Currency::class)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'isActive' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toAccountData(): array
    {
        $data = $this->validated();

        if (array_key_exists('isActive', $data)) {
            $data['is_active'] = $data['isActive'];
            unset($data['isActive']);
        }

        return $data;
    }
}
