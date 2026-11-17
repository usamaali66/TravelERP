<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveDepartmentRequest;
use App\Models\Department;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * @extends ResourceController<Department>
 */
class DepartmentController extends ResourceController
{
    protected string $model = Department::class;

    protected string $routeBase = 'people.departments';

    protected string $feature = 'department';

    protected string $singular = 'Department';

    protected string $plural = 'Departments';

    protected string $request = SaveDepartmentRequest::class;

    protected array $sortable = ['name', 'users_count', 'created_at'];

    protected function query(Request $request): Builder
    {
        return Department::query()->withCount('users');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Department', 'sort' => true],
            ['key' => 'users_count', 'label' => 'Employees', 'sort' => true],
            ['key' => 'created_at', 'label' => 'Added', 'sort' => true, 'type' => 'date'],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'label' => 'Department name', 'required' => true, 'full' => true, 'attributes' => ['maxlength' => 120, 'autofocus' => true]],
        ];
    }

    protected function deleteBlocker(Model $record): ?string
    {
        $count = $record->users()->count();

        return $count > 0 ? "This department is used by {$count} employee(s). Move them to another department first." : null;
    }
}
