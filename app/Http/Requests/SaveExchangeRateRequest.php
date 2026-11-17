<?php

namespace App\Http\Requests;

use App\Models\Currency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveExchangeRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'currency_code' => ['required', Rule::exists('currencies', 'code')->where('is_base', false)],
            'rate_to_gbp' => ['required', 'numeric', 'gt:0', 'max:1000000', 'decimal:0,8'],
            'effective_date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['currency_code.exists' => 'Choose a currency other than '.Currency::BASE.' (the base currency is always 1).'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['currency_code' => 'currency', 'rate_to_gbp' => 'rate'];
    }
}
