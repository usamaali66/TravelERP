<?php

namespace App\Http\Requests;

use App\Support\Lookup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Send payment request": a plain e-mail with a pasted link or the bank details.
 */
class PaymentRequestRequest extends FormRequest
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
            'method' => ['required', Rule::in(Lookup::keys('payment_methods'))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'message' => ['nullable', 'string', 'max:2000'],
            'link' => ['nullable', 'url:https,http', 'max:1000'],
        ];
    }
}
