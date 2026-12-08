<?php

namespace App\Http\Requests\Api\Budgets;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CopyBudgetsRequest extends FormRequest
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
            'fromYear' => ['required', 'integer', 'min:2020', 'max:2100'],
            'fromMonth' => ['nullable', 'integer', 'min:1', 'max:12'],
            'toYear' => ['required', 'integer', 'min:2020', 'max:2100'],
            'toMonth' => ['nullable', 'integer', 'min:1', 'max:12'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $fromMonth = $this->input('fromMonth');
            $toMonth = $this->input('toMonth');

            if (($fromMonth === null) !== ($toMonth === null)) {
                $validator->errors()->add('toMonth', 'Source and target periods must both be monthly or both yearly.');
            } elseif ((int) $this->input('fromYear') === (int) $this->input('toYear') && $fromMonth == $toMonth) {
                $validator->errors()->add('toMonth', 'Pick a target period different from the source.');
            }
        }];
    }
}
