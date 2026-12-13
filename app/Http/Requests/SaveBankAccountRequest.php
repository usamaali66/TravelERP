<?php

namespace App\Http\Requests;

use App\Models\Currency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBankAccountRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'bank' => ['nullable', 'string', 'max:120'],
            'currency' => ['required', Rule::in(Currency::codes())],
            'last4' => ['nullable', 'digits:4'],
            'is_active' => ['nullable', 'boolean'],
            'opening_balance' => ['nullable', 'numeric', 'between:-999999999,999999999'],
        ];
    }
}
