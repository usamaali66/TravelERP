<?php

namespace App\Http\Requests;

use App\Enums\PenaltyTarget;
use App\Models\Currency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRestrictionRuleRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:150'],
            'applies_to' => ['required', Rule::enum(PenaltyTarget::class)],
            'default_amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['required', Rule::in(Currency::codes())],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
