<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveLookupRequest;
use App\Models\LookupValue;
use App\Support\Lookup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Dropdown lists the client may change without code: add, rename, reorder, deactivate.
 * A value that records already use cannot be deleted (deactivate it instead).
 *
 * @extends ResourceController<LookupValue>
 */
class LookupController extends ResourceController
{
    /** Where each list's key is stored, so "in use" can be checked: group => [[table, column], ...]. */
    private const USAGE = [
        'titles' => [['bookings', 'title'], ['booking_passengers', 'title'], ['customers', 'title']],
        'booking_classes' => [['bookings', 'booking_class']],
        'flight_types' => [['bookings', 'flight_type']],
        'payment_methods' => [['bookings', 'payment_method'], ['booking_payments', 'method'], ['supplier_payments', 'method']],
        'payment_sources' => [['booking_payments', 'source']],
        'document_categories' => [['documents', 'category']],
        'followup_outcomes' => [['follow_ups', 'outcome']],
    ];

    protected string $model = LookupValue::class;

    protected string $routeBase = 'admin.lookups';

    protected string $feature = 'lookup';

    protected string $singular = 'Lookup value';

    protected string $plural = 'Lookups';

    protected string $request = SaveLookupRequest::class;

    protected string $titleAttribute = 'label';

    protected string $formHelp = 'The label is what staff see and can be renamed at any time. The key is what records store, so it is fixed once created.';

    public function index(Request $request): View
    {
        $values = LookupValue::query()->orderBy('sort')->orderBy('id')->get()->groupBy('group');

        return view('admin.lookups.index', [
            'groups' => Lookup::groups(),
            'values' => $values,
            'active' => array_key_exists((string) $request->query('group'), Lookup::groups()) ? (string) $request->query('group') : array_key_first(Lookup::groups()),
        ]);
    }

    /**
     * Drag-and-drop order: ids in their new order for one group.
     */
    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'group' => ['required', 'string'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach (array_values($data['ids']) as $position => $id) {
                $value = LookupValue::query()->where('group', $data['group'])->find($id);
                $value?->update(['sort' => ($position + 1) * 10]);
            }
        });

        Lookup::flush();

        return response()->json(['message' => 'Order saved']);
    }

    protected function columns(): array
    {
        return [
            ['key' => 'label', 'label' => 'Label'],
            ['key' => 'group', 'label' => 'List', 'value' => fn (LookupValue $row): string => Lookup::groups()[$row->group] ?? $row->group],
            ['key' => 'key', 'label' => 'Key'],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'active'],
        ];
    }

    protected function fields(?Model $record): array
    {
        $locked = $record !== null ? ['disabled' => true] : [];

        return [
            ['name' => 'group', 'label' => 'List', 'type' => 'select', 'options' => Lookup::groups(), 'required' => true,
                'default' => request('group'), 'attributes' => $locked],
            ['name' => 'label', 'label' => 'Label', 'required' => true, 'attributes' => ['maxlength' => 120, 'autofocus' => true]],
            ['name' => 'key', 'label' => 'Key', 'hint' => $record ? 'Fixed: records store this key.' : 'Optional. Leave empty to build it from the label.',
                'attributes' => ['maxlength' => 60, ...($record ? ['readonly' => true] : [])]],
            ['name' => 'sort', 'label' => 'Order', 'type' => 'number', 'hint' => 'Lower numbers come first. You can also drag rows in the list.',
                'default' => 100, 'attributes' => ['min' => 0, 'step' => 1]],
            ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => true, 'full' => true,
                'hint' => 'Inactive values are hidden from new records but stay on existing ones.'],
        ];
    }

    protected function prepare(array $data, ?Model $record): array
    {
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $data['sort'] = (int) ($data['sort'] ?? 100);

        return $data;
    }

    protected function saved(Model $record, bool $created): void
    {
        Lookup::flush();
    }

    protected function deleteBlocker(Model $record): ?string
    {
        foreach (self::USAGE[$record->group] ?? [] as [$table, $column]) {
            if (DB::table($table)->where($column, $record->key)->exists()) {
                return 'This value is used by existing records, so it cannot be deleted. Deactivate it instead: it then disappears from new forms.';
            }
        }

        return null;
    }

    public function destroy(int $id): RedirectResponse
    {
        $response = parent::destroy($id);
        Lookup::flush();

        return $response;
    }
}
