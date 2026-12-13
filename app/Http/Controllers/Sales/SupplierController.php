<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveSupplierRequest;
use App\Models\Currency;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * @extends ResourceController<Supplier>
 */
class SupplierController extends ResourceController
{
    protected string $model = Supplier::class;

    protected string $routeBase = 'sales.suppliers';

    protected string $feature = 'supplier';

    protected string $singular = 'Supplier';

    protected string $plural = 'Suppliers';

    protected string $request = SaveSupplierRequest::class;

    protected array $search = ['name', 'email', 'phone', 'contact_person'];

    protected array $sortable = ['name', 'billing_currency', 'bookings_count', 'created_at'];

    protected bool $exportable = true;

    protected function query(Request $request): Builder
    {
        return Supplier::query()->withCount('bookings');
    }

    protected function filters(): array
    {
        return [
            ['name' => 'billing_currency', 'label' => 'Currency', 'options' => array_combine(Currency::codes(), Currency::codes())],
            ['name' => 'is_active', 'label' => 'Status', 'options' => ['1' => 'Active', '0' => 'Inactive']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Supplier', 'sort' => true],
            ['key' => 'contact_person', 'label' => 'Contact'],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'email', 'label' => 'E-mail'],
            ['key' => 'billing_currency', 'label' => 'Currency', 'sort' => true],
            ['key' => 'bookings_count', 'label' => 'Bookings', 'sort' => true],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'active'],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'label' => 'Supplier name', 'required' => true, 'attributes' => ['maxlength' => 150]],
            ['name' => 'contact_person', 'label' => 'Contact person'],
            ['name' => 'phone', 'label' => 'Phone'],
            ['name' => 'email', 'label' => 'E-mail', 'type' => 'email'],
            ['name' => 'billing_currency', 'label' => 'Billing currency', 'type' => 'select', 'required' => true,
                'options' => array_combine(Currency::codes(), Currency::codes()), 'default' => 'GBP', 'placeholder' => false],
            ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
            ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => true, 'full' => true,
                'hint' => 'Inactive suppliers are hidden from the booking form.'],
        ];
    }

    protected function prepare(array $data, ?Model $record): array
    {
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }

    protected function deleteBlocker(Model $record): ?string
    {
        $count = $record->bookings()->withTrashed()->count();

        if ($count > 0) {
            return "This supplier is used by {$count} booking(s), so it cannot be deleted. Deactivate it instead.";
        }

        return $record->costs()->exists() ? 'This supplier has ticket costs in the ledger, so it cannot be deleted. Deactivate it instead.' : null;
    }
}
