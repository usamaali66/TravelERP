<?php

namespace App\Http\Requests;

use App\Models\Currency;
use App\Services\Documents\DocumentService;
use App\Support\Lookup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePaymentRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'currency' => ['required', Rule::in(Currency::codes())],
            'paid_at' => ['required', 'date', 'before_or_equal:'.company_today()->toDateString()],
            'method' => ['required', Rule::in(Lookup::keys('payment_methods'))],
            'source' => ['required', Rule::in(Lookup::keys('payment_sources'))],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'receipt_file' => ['nullable', ...DocumentService::receiptFileRules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['paid_at' => 'payment date', 'receipt_file' => 'receipt'];
    }
}
