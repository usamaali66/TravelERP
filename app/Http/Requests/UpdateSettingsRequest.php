<?php

namespace App\Http\Requests;

use App\Models\Currency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The settings form: settings[key] for every key in config/yourflights.php.
 * Rules come from each setting's type, plus the few special cases below.
 */
class UpdateSettingsRequest extends FormRequest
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
        $rules = ['settings' => ['required', 'array']];

        foreach (config('yourflights.settings') as $key => [, $type]) {
            $rules["settings.{$key}"] = match ($type) {
                'int' => ['required', 'integer', 'min:0', 'max:100000'],
                'decimal' => ['required', 'numeric', 'min:0', 'max:99999999'],
                'bool' => ['nullable', 'boolean'],
                'time' => ['required', 'date_format:H:i'],
                'text' => ['nullable', 'string', 'max:5000'],
                'image' => ['nullable', 'file', 'mimetypes:image/png,image/jpeg,image/webp,image/svg+xml', 'max:1024'],
                default => ['nullable', 'string', 'max:255'],
            };
        }

        return [
            ...$rules,
            'settings.company_name' => ['required', 'string', 'max:120'],
            'settings.company_email' => ['nullable', 'email', 'max:255'],
            'settings.invoice_terms' => ['nullable', 'string', 'max:30000'],
            'settings.timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'settings.attendance_timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'settings.base_currency' => ['required', Rule::in(Currency::codes())],
            'settings.invoice_prefix' => ['required', 'alpha_num', 'max:10'],
            'settings.reminder_send_days' => ['required', 'regex:/^\d{1,3}(\s*,\s*\d{1,3})*$/'],
            'settings.upload_allowed_types' => ['required', 'regex:/^[a-z0-9]+(\s*,\s*[a-z0-9]+)*$/i'],
            'settings.target_alert_percent' => ['required', 'integer', 'between:1,100'],
            'settings.working_days_per_month' => ['required', 'integer', 'between:1,31'],
            'settings.lates_per_day' => ['required', 'integer', 'between:1,100'],
            'settings.late_fine_amount_pkr' => ['required', 'numeric', 'between:0,1000000'],
            'settings.page_size' => ['required', 'integer', 'between:5,200'],
            'settings.session_timeout_minutes' => ['required', 'integer', 'between:1,1440'],
            'settings.upload_max_mb' => ['required', 'integer', 'between:1,100'],
            'settings.reconcile_fee_tolerance_percent' => ['required', 'numeric', 'between:0,100'],
            'settings.top_performers_count' => ['required', 'integer', 'between:1,20'],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $min = (int) $this->input('settings.reminder_min_days');
                $max = (int) $this->input('settings.reminder_max_days');

                if ($min > $max) {
                    $validator->errors()->add('settings.reminder_max_days', 'The reminder window must end on or after the day it starts.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];
        foreach (config('yourflights.settings') as $key => [, , , $label]) {
            $attributes["settings.{$key}"] = mb_strtolower($label);
        }

        return $attributes;
    }
}
