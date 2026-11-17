<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveCustomerRequest;
use App\Models\Customer;
use App\Services\Booking\CustomerService;
use App\Support\Lookup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * @extends ResourceController<Customer>
 */
class CustomerController extends ResourceController
{
    protected string $model = Customer::class;

    protected string $routeBase = 'sales.customers';

    protected string $feature = 'customer';

    protected string $singular = 'Customer';

    protected string $plural = 'Customers';

    protected string $request = SaveCustomerRequest::class;

    protected array $search = ['name', 'phone', 'email', 'post_code'];

    protected array $sortable = ['name', 'bookings_count', 'created_at'];

    protected bool $exportable = true;

    protected string $formHelp = 'Editing a customer never changes old bookings: each booking keeps its own copy of the customer details.';

    public function __construct(private readonly CustomerService $customers) {}

    protected function query(Request $request): Builder
    {
        return $this->customers->visibleTo($this->user())->withCount('bookings');
    }

    public function show(int $id): View
    {
        $customer = $this->find($id);
        $user = $this->user();

        return view('sales.customers.show', [
            'customer' => $customer,
            'history' => $this->customers->history($customer),
            'canOpen' => fn ($booking) => $booking->isVisibleTo($user),
        ]);
    }

    /**
     * Returning-customer suggestions for the booking form (debounced, max 8, scoped).
     */
    public function suggest(Request $request): JsonResponse
    {
        $matches = $this->customers->suggest($this->user(), (string) $request->query('q', ''));

        return response()->json([
            'data' => $matches->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'title' => $customer->title,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'post_code' => $customer->post_code,
                'label' => trim($customer->name.' · '.($customer->phone ?: $customer->email)),
            ])->values(),
        ]);
    }

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Customer', 'sort' => true, 'value' => fn (Customer $row): string => $row->displayName()],
            ['key' => 'phone', 'label' => 'Phone'],
            ['key' => 'email', 'label' => 'E-mail'],
            ['key' => 'post_code', 'label' => 'Post code'],
            ['key' => 'bookings_count', 'label' => 'Bookings', 'sort' => true],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'title', 'label' => 'Title', 'type' => 'select', 'options' => Lookup::options('titles', $record?->title)],
            ['name' => 'name', 'label' => 'Name', 'required' => true, 'attributes' => ['maxlength' => 150]],
            ['name' => 'phone', 'label' => 'Phone', 'hint' => 'International format, for example +44 7700 900123'],
            ['name' => 'email', 'label' => 'E-mail', 'type' => 'email'],
            ['name' => 'post_code', 'label' => 'Post code'],
        ];
    }

    protected function deleteBlocker(Model $record): ?string
    {
        $count = $record->bookings()->withTrashed()->count();

        return $count > 0 ? "This customer has {$count} booking(s), so it cannot be deleted." : null;
    }
}
