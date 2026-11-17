<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveDesignationRequest;
use App\Models\Designation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * @extends ResourceController<Designation>
 */
class DesignationController extends ResourceController
{
    protected string $model = Designation::class;

    protected string $routeBase = 'people.designations';

    protected string $feature = 'designation';

    protected string $singular = 'Designation';

    protected string $plural = 'Designations';

    protected string $request = SaveDesignationRequest::class;

    protected array $sortable = ['name', 'users_count', 'created_at'];

    protected function query(Request $request): Builder
    {
        return Designation::query()->withCount('users');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Designation', 'sort' => true],
            ['key' => 'users_count', 'label' => 'Employees', 'sort' => true],
            ['key' => 'created_at', 'label' => 'Added', 'sort' => true, 'type' => 'date'],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'label' => 'Designation name', 'required' => true, 'full' => true, 'attributes' => ['maxlength' => 120, 'autofocus' => true]],
        ];
    }

    protected function deleteBlocker(Model $record): ?string
    {
        $count = $record->users()->count();

        return $count > 0 ? "This designation is used by {$count} employee(s). Change their designation first." : null;
    }
}
