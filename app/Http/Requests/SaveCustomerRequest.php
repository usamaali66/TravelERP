<?php

namespace App\Http\Requests;

use App\Support\Lookup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCustomerRequest extends FormRequest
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
            'title' => ['nullable', Rule::in(Lookup::keys('titles'))],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'post_code' => ['nullable', 'string', 'max:20'],
        ];
    }
}
