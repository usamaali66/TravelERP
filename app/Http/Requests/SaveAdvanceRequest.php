<?php

namespace App\Http\Requests;

use App\Enums\AdvanceStatus;
use App\Models\Advance;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveAdvanceRequest extends FormRequest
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
        $creating = $this->route('id') === null;

        return [
            'user_id' => [$creating ? 'required' : 'nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'monthly_repayment' => ['required', 'numeric', 'gt:0', 'lte:amount'],
            'given_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Only one open advance per person.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->route('id') !== null) {
                    return;
                }

                $open = Advance::query()->where('user_id', (int) $this->input('user_id'))->where('status', AdvanceStatus::Open->value)->exists();
                if ($open) {
                    $validator->errors()->add('user_id', 'This person already has an open advance. It must be repaid first.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['monthly_repayment.lte' => 'The monthly repayment cannot be more than the amount.'];
    }
}
