<?php

namespace App\Http\Requests\Api\Reminders;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveReminderRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'categoryId' => ['nullable', 'uuid', Rule::exists('categories', 'id')->where(fn ($query) => $query->where('user_id', $this->user()->id)->orWhereNull('user_id'))],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'dueDate' => ['required', 'date'],
            'isRecurring' => ['sometimes', 'boolean'],
            'frequency' => ['nullable', 'required_if_accepted:isRecurring', Rule::in(['monthly', 'yearly'])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reminderData(): array
    {
        $recurring = (bool) $this->validated('isRecurring', false);

        return [
            'title' => $this->validated('title'),
            'description' => $this->validated('description'),
            'category_id' => $this->validated('categoryId'),
            'amount' => $this->validated('amount'),
            'due_date' => $this->validated('dueDate'),
            'is_recurring' => $recurring,
            'frequency' => $recurring ? $this->validated('frequency') : null,
        ];
    }
}
