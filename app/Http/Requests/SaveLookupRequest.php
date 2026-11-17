<?php

namespace App\Http\Requests;

use App\Models\LookupValue;
use App\Support\Lookup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * The key is what records store, so it is fixed once created; the label can be renamed freely.
     */
    protected function prepareForValidation(): void
    {
        $existing = $this->route('id') ? LookupValue::query()->find($this->route('id')) : null;

        if ($existing !== null) {
            $this->merge(['group' => $existing->group, 'key' => $existing->key]);

            return;
        }

        $key = trim((string) $this->input('key'));
        $this->merge(['key' => Str::slug($key !== '' ? $key : (string) $this->input('label'), '_')]);
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'group' => ['required', Rule::in(array_keys(Lookup::groups()))],
            'label' => ['required', 'string', 'max:120'],
            'key' => [
                'required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('lookup_values', 'key')->where('group', (string) $this->input('group'))->ignore($this->route('id')),
            ],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['key.unique' => 'This list already has a value with that key.'];
    }
}
