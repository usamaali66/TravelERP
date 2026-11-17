<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveAirlineRequest;
use App\Models\Airline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * @extends ResourceController<Airline>
 */
class AirlineController extends ResourceController
{
    protected string $model = Airline::class;

    protected string $routeBase = 'sales.airlines';

    protected string $feature = 'airline';

    protected string $singular = 'Airline';

    protected string $plural = 'Airlines';

    protected string $request = SaveAirlineRequest::class;

    protected array $search = ['code', 'name', 'via_note'];

    protected array $sortable = ['code', 'name', 'bookings_count'];

    protected string $defaultSort = 'code';

    protected bool $exportable = true;

    protected function query(Request $request): Builder
    {
        return Airline::query()->withCount('bookings');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Code', 'sort' => true],
            ['key' => 'name', 'label' => 'Airline', 'sort' => true],
            ['key' => 'via_note', 'label' => 'Via note'],
            ['key' => 'bookings_count', 'label' => 'Bookings', 'sort' => true],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'code', 'label' => 'Code', 'required' => true, 'hint' => 'IATA code, for example EK', 'attributes' => ['maxlength' => 10]],
            ['name' => 'name', 'label' => 'Airline name', 'required' => true, 'attributes' => ['maxlength' => 150]],
            ['name' => 'via_note', 'label' => 'Via note', 'full' => true, 'hint' => 'Usual transit point, for example "via Dubai"'],
        ];
    }

    protected function prepare(array $data, ?Model $record): array
    {
        $data['code'] = strtoupper(trim((string) $data['code']));

        return $data;
    }

    protected function deleteBlocker(Model $record): ?string
    {
        $count = $record->bookings()->withTrashed()->count();

        return $count > 0 ? "This airline is used by {$count} booking(s), so it cannot be deleted." : null;
    }
}
