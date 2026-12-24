<?php

namespace App\Http\Requests\Api\Statements;

use App\Models\IncomeAnswer;
use App\Services\CsvTransactionParser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Preview and import choices. Anything left out falls back to what the
 * parser guessed from the file.
 */
class StatementOptionsRequest extends FormRequest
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
        $importing = $this->routeIs('api.statements.import');

        return [
            'accountId' => [$importing ? 'required' : 'nullable', 'uuid', Rule::exists('accounts', 'id')->where('user_id', $this->user()->id)],
            'hasHeader' => ['sometimes', 'boolean'],
            'mapping' => ['sometimes', 'array:'.implode(',', CsvTransactionParser::FIELDS)],
            'mapping.*' => ['nullable', 'integer', 'min:0'],
            'dateOrder' => ['sometimes', Rule::in(CsvTransactionParser::DATE_ORDERS)],
            'positiveIsExpense' => ['sometimes', 'boolean'],
            'autoCategorize' => ['sometimes', 'boolean'],
            'addOpeningBalance' => ['sometimes', 'boolean'],
            'adjustBalance' => ['sometimes', 'boolean'],
            'moveOpening' => ['sometimes', 'boolean'],
            'importBillPayments' => ['sometimes', 'boolean'],
            'confirmIncome' => ['sometimes', 'boolean'],
            'moneyIn' => ['sometimes', 'array', 'max:1000'],
            'moneyIn.*.key' => ['required', 'string', 'max:191'],
            'moneyIn.*.answer' => ['required', 'string', Rule::in(IncomeAnswer::ANSWERS)],
            'password' => ['nullable', 'string', 'max:255'],
            'retry' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function options(): array
    {
        $map = [
            'hasHeader' => 'has_header', 'mapping' => 'mapping', 'dateOrder' => 'date_order',
            'positiveIsExpense' => 'positive_is_expense', 'autoCategorize' => 'auto_categorize',
            'addOpeningBalance' => 'add_opening_balance',
            'adjustBalance' => 'adjust_balance',
            'moveOpening' => 'move_opening',
            'importBillPayments' => 'import_bill_payments',
            'confirmIncome' => 'confirm_income',
            'password' => 'password', 'retry' => 'retry',
        ];

        $options = [];
        foreach ($map as $input => $option) {
            if ($this->has($input) && $this->validated($input) !== null) {
                $options[$option] = $this->validated($input);
            }
        }

        if ($this->has('moneyIn')) {
            $options['money_in'] = array_column($this->validated('moneyIn'), 'answer', 'key');
        }

        return $options;
    }
}
