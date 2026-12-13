<?php

namespace App\Http\Requests;

use App\Models\DraftType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveDraftTypeRequest extends FormRequest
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
            'is_active' => ['nullable', 'boolean'],
            'fields_text' => ['required', 'string', 'max:10000'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $lines = array_filter(array_map('trim', preg_split('/\R/', (string) $this->input('fields_text')) ?: []));
                $keys = [];

                foreach ($lines as $number => $line) {
                    $parts = array_map('trim', explode('|', $line));
                    $type = explode(':', $parts[2] ?? 'text')[0];

                    if (count($parts) < 3 || ! preg_match('/^[a-z][a-z0-9_]*$/', $parts[0]) || $parts[1] === '' || ! in_array($type, DraftType::FIELD_TYPES, true)) {
                        $validator->errors()->add('fields_text', 'Line '.($number + 1).' must look like: key | Label | type. Keys use lower-case letters, digits and _.');

                        return;
                    }
                    if (in_array($parts[0], $keys, true)) {
                        $validator->errors()->add('fields_text', 'The key "'.$parts[0].'" is used twice.');

                        return;
                    }
                    $keys[] = $parts[0];
                }

                if ($keys === []) {
                    $validator->errors()->add('fields_text', 'Add at least one field.');
                }
            },
        ];
    }

    /**
     * Turn the text lines into the fields_schema array.
     *
     * @return list<array{key: string, label: string, type: string, required: bool, options?: list<string>, prefill?: string, template?: string}>
     */
    public static function parse(string $text): array
    {
        $fields = [];

        foreach (array_filter(array_map('trim', preg_split('/\R/', $text) ?: [])) as $line) {
            $parts = array_map('trim', explode('|', $line));
            [$type, $options] = array_pad(explode(':', $parts[2], 2), 2, null);
            $flags = array_slice($parts, 3);

            $field = [
                'key' => $parts[0],
                'label' => $parts[1],
                'type' => $type,
                'required' => in_array('required', $flags, true),
            ];
            if ($type === 'select') {
                $field['options'] = array_values(array_filter(array_map('trim', explode(',', (string) $options))));
            }
            foreach ($flags as $flag) {
                if (str_starts_with($flag, 'prefill:')) {
                    $field['prefill'] = substr($flag, 8);
                }
                if (str_starts_with($flag, 'template:')) {
                    $field['template'] = trim(substr($flag, 9));
                }
            }

            $fields[] = $field;
        }

        return $fields;
    }
}
