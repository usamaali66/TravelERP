<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\Access\ScopeResolver;
use Illuminate\Contracts\Validation\Rule as RuleContract;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * The employee form (section 14.1): login, work, personal, pay and time.
 */
class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<ValidationRule|RuleContract|\Stringable|string>>
     */
    public function rules(): array
    {
        $id = $this->route('id');
        $creating = $id === null;

        return [
            // Login
            'name' => ['required', 'string', 'max:120', Rule::unique('users', 'name')->ignore($id)],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            // Changing an existing password is for the Creator only; anyone adding a user still gives a first password.
            'password' => $creating || $this->user()?->canSetPasswords()
                ? [$creating ? 'required' : 'nullable', 'string', Password::defaults()]
                : ['prohibited'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'is_active' => ['nullable', 'boolean'],

            // Work
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'designation_id' => ['nullable', 'integer', Rule::exists('designations', 'id')],
            'vehicle' => ['nullable', 'string', 'max:120'],
            'joining_date' => ['nullable', 'date'],
            'reports_to_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'discord_user' => ['nullable', 'string', 'max:120'],
            'photo' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],

            // Personal
            'legal_name' => ['nullable', 'string', 'max:150'],
            'id_number' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_current' => ['nullable', 'string', 'max:255'],
            'address_permanent' => ['nullable', 'string', 'max:255'],
            'degrees' => ['nullable', 'string', 'max:255'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],

            // Pay and time (salary in PKR, set per person; there is no default salary)
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'security_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'holiday_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'shift_start' => ['required', 'date_format:H:i'],
            'shift_end' => ['required', 'date_format:H:i', 'different:shift_start'],

            // Optimistic lock: the profile's updated_at when the form was opened.
            'version' => ['nullable', 'string'],
        ];
    }

    /**
     * A person cannot report to themselves or to someone in their own team (no loops).
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $id = $this->route('id');
                $managerId = $this->input('reports_to_id');

                if ($id === null || $managerId === null || $managerId === '') {
                    return;
                }

                $user = User::query()->find($id);
                if ($user !== null && in_array((int) $managerId, app(ScopeResolver::class)->teamIds($user), true)) {
                    $validator->errors()->add('reports_to_id', 'A person cannot report to themselves or to someone in their own team.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'role_id' => 'role',
            'department_id' => 'department',
            'designation_id' => 'designation',
            'reports_to_id' => 'manager',
            'legal_name' => 'original name',
            'id_number' => 'ID number',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['shift_end.different' => 'The shift end must differ from the shift start. An end earlier than the start is an overnight shift.'];
    }
}
