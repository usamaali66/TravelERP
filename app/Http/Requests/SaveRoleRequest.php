<?php

namespace App\Http\Requests;

use App\Enums\DataScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Role name plus the permission grid: grid[feature][view|create|edit|update|delete|scope].
 * The server normalizes the dependency rules on save (PermissionService::normalize).
 */
class SaveRoleRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:80', Rule::unique('roles', 'name')->ignore($this->route('id'))],
            'grid' => ['nullable', 'array'],
            'grid.*' => ['array'],
            'grid.*.view' => ['nullable', 'boolean'],
            'grid.*.create' => ['nullable', 'boolean'],
            'grid.*.edit' => ['nullable', 'boolean'],
            'grid.*.update' => ['nullable', 'boolean'],
            'grid.*.delete' => ['nullable', 'boolean'],
            'grid.*.scope' => ['nullable', Rule::enum(DataScope::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'role name'];
    }
}
