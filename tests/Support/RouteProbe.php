<?php

namespace Tests\Support;

use App\Models\Advance;
use App\Models\Airline;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Designation;
use App\Models\DraftType;
use App\Models\FollowUp;
use App\Models\Inquiry;
use App\Models\LookupValue;
use App\Models\Penalty;
use App\Models\RestrictionRule;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierAdjustment;
use App\Models\SupplierCost;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Services\Booking\DraftService;
use App\Services\Documents\DocumentService;
use App\Services\Leave\LeaveService;
use App\Services\Payroll\PayrollService;
use App\Services\Payroll\SecurityDepositService;
use App\Support\PermissionMap;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use RuntimeException;

/**
 * Drives the permission-matrix and smoke tests: lists every application route and builds
 * the URL parameters each one needs, using records the acting user is allowed to reach.
 *
 * When a module adds routes with parameters, add its fixture to fixtures() below;
 * a route without a fixture makes the matrix test fail on purpose.
 */
class RouteProbe
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(private readonly User $actor) {}

    /**
     * Every named route that belongs to the application (vendor and framework routes excluded).
     *
     * @return list<Route>
     */
    public static function routes(): array
    {
        $routes = [];

        foreach (RouteFacade::getRoutes() as $route) {
            $name = $route->getName();
            $action = (string) ($route->getAction('controller') ?? '');

            if ($name === null || ! str_starts_with($action, 'App\\')) {
                continue;
            }

            $routes[] = $route;
        }

        return $routes;
    }

    /**
     * Routes behind sign-in (everything except the login page and the public API).
     *
     * @return list<Route>
     */
    public static function guardedRoutes(): array
    {
        return array_values(array_filter(
            self::routes(),
            fn (Route $route): bool => ! in_array($route->getName(), ['login', 'login.store', 'brand.logo'], true)
                && ! str_starts_with((string) $route->getName(), 'api.public.')
                && ! str_starts_with((string) $route->getName(), 'cron.') // guarded by CRON_KEY instead of sign-in
        ));
    }

    /**
     * What the seeded grid says about a role and a route: true = allowed, false = denied.
     */
    public static function expected(User $user, Route $route): bool
    {
        $requirements = PermissionMap::for($route->getName());

        if ($requirements === null) {
            return false;
        }

        if ($requirements === PermissionMap::ALWAYS) {
            return true;
        }

        foreach ($requirements as [$feature, $switch]) {
            if (! $user->canDo($feature, $switch)) {
                return false;
            }
        }

        return true;
    }

    public static function method(Route $route): string
    {
        return collect($route->methods())->first(fn (string $method): bool => $method !== 'HEAD') ?? 'GET';
    }

    public function url(Route $route): string
    {
        $parameters = [];

        foreach ($route->parameterNames() as $parameter) {
            $parameters[$parameter] = $this->parameter((string) $route->getName(), $parameter);
        }

        return route($route->getName(), $parameters, false);
    }

    /**
     * One booking owned by the actor (so it is inside every scope).
     */
    private function booking(): Booking
    {
        return $this->cache['__booking'] ??= Booking::factory()->ownedBy($this->actor)->create();
    }

    private function bankAccount(): BankAccount
    {
        return $this->cache['__bank'] ??= BankAccount::query()->create(['name' => 'Probe account', 'currency' => 'GBP']);
    }

    private function parameter(string $routeName, string $parameter): mixed
    {
        foreach ($this->fixtures() as $prefix => $factory) {
            if ($routeName === $prefix || str_starts_with($routeName, $prefix.'.')) {
                return $this->cache[$prefix] ??= $factory();
            }
        }

        throw new RuntimeException("RouteProbe has no fixture for route [{$routeName}] parameter [{$parameter}]. Add one in tests/Support/RouteProbe.php.");
    }

    /**
     * Route-name prefix => factory of the record (or key) used for its {parameter}.
     * Records are created inside the acting user's data scope, so a refusal can only come from a missing switch.
     *
     * @return array<string, callable(): mixed>
     */
    private function fixtures(): array
    {
        return [
            'people.roles' => fn () => Role::query()->create(['name' => 'Probe role', 'slug' => 'probe-role'])->id,
            'people.users' => fn () => User::factory()->create(['reports_to_id' => $this->actor->id])->id,
            'people.departments' => fn () => Department::query()->create(['name' => 'Probe department'])->id,
            'people.designations' => fn () => Designation::query()->create(['name' => 'Probe designation'])->id,
            'sales.suppliers' => fn () => Supplier::query()->create(['name' => 'Probe supplier', 'billing_currency' => 'GBP'])->id,
            'sales.airlines' => fn () => Airline::query()->create(['code' => 'PB', 'name' => 'Probe Air'])->id,
            'sales.customers' => fn () => Customer::query()->create(['name' => 'Probe Customer', 'phone' => '+44 7700 900999'])->id,
            'sales.bookings' => fn () => $this->booking()->id,
            'sales.payments.create' => fn () => $this->booking()->id,
            'sales.payments.store' => fn () => $this->booking()->id,
            'sales.payments.request' => fn () => $this->booking()->id,
            'sales.payments.request-send' => fn () => $this->booking()->id,
            'sales.payments' => fn () => $this->booking()->payments()->create([
                'amount' => '10.00', 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => '10.00',
                'method' => 'bank_transfer', 'source' => 'bank_transfer', 'paid_at' => now()->toDateString(),
            ])->id,
            'sales.documents.store' => fn () => $this->booking()->id,
            'sales.documents.flight-image' => fn () => $this->booking()->id,
            'sales.documents' => fn () => app(DocumentService::class)->upload($this->booking(), UploadedFile::fake()->image('probe.jpg'), 'visa', $this->actor)->id,
            'sales.drafts.create' => fn () => null,
            'sales.drafts' => fn () => app(DraftService::class)->create(
                $this->booking(),
                DraftType::query()->where('slug', DraftType::DATE_CHANGE)->firstOrFail(),
                ['old_departure_date' => '2026-01-01', 'new_departure_date' => '2026-02-01'],
                null,
                $this->actor,
            )->id,
            'sales.draft-types' => fn () => DraftType::query()->create(['name' => 'Probe type', 'slug' => 'probe-type', 'fields_schema' => [['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'required' => false]]])->id,
            'sales.inquiries' => fn () => Inquiry::query()->create(['name' => 'Probe Lead', 'email' => 'lead@example.test', 'status' => 'intake', 'assigned_to' => $this->actor->id])->id,
            'sales.followups' => fn () => FollowUp::query()->create(['booking_id' => $this->booking()->id, 'type' => 'payment_call', 'assigned_to' => $this->actor->id, 'scheduled_at' => now()->addDay()])->id,
            'sales.performance.agent' => fn () => $this->actor->id,
            'people.leaves' => function (): int {
                // Someone who reports to the actor (a manager may not decide their own leave).
                $member = User::factory()->create(['reports_to_id' => $this->actor->id]);

                return app(LeaveService::class)->apply($member, '2026-03-02', '2026-03-03', null, $this->actor)->id;
            },
            'people.restrictions' => fn () => RestrictionRule::query()->create(['name' => 'Probe rule', 'default_amount' => 500, 'currency' => 'PKR', 'applies_to' => 'agent'])->id,
            'people.penalties' => fn () => Penalty::query()->create(['applies_to' => 'agent', 'user_id' => $this->actor->id, 'amount' => 100, 'currency' => 'PKR', 'penalty_date' => '2026-03-01', 'status' => 'active'])->id,
            'people.securities' => fn () => app(SecurityDepositService::class)->account($this->actor)->id,
            'people.advances' => fn () => Advance::query()->create(['user_id' => $this->actor->id, 'amount' => 10000, 'monthly_repayment' => 1000, 'balance_remaining' => 10000, 'given_on' => '2026-01-01', 'status' => 'open'])->id,
            'people.salaries' => fn () => app(PayrollService::class)->save($this->actor, 2025, 1, [], $this->actor)->id,
            'people.my-salary' => fn () => app(PayrollService::class)->save($this->actor, 2025, 2, [], $this->actor)->id,
            'finance.ledger' => fn () => $this->booking()->supplier_id,
            'finance.ledger-payments' => fn () => SupplierPayment::query()->create(['supplier_id' => $this->booking()->supplier_id, 'paid_on' => '2026-03-01', 'amount' => 100, 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => 100])->id,
            'finance.ledger-costs' => fn () => SupplierCost::factory()->create(['supplier_id' => $this->booking()->supplier_id])->id,
            'finance.ledger-adjustments' => fn () => SupplierAdjustment::query()->create(['supplier_id' => $this->booking()->supplier_id, 'adjusted_on' => '2026-03-01', 'kind' => 'refund', 'direction' => 'decrease', 'amount' => 10, 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => 10])->id,
            'finance.bank-accounts' => fn () => BankAccount::query()->create(['name' => 'Probe deletable', 'currency' => 'GBP'])->id,
            'finance.bank-imports' => fn () => BankStatementImport::query()->create(['bank_account_id' => $this->bankAccount()->id, 'original_name' => 'probe.csv'])->id,
            'finance.bank-lines' => fn () => BankStatementLine::query()->create(['bank_account_id' => $this->bankAccount()->id, 'line_date' => '2026-03-01', 'amount' => 50, 'status' => 'unmatched'])->id,
            'admin.lookups' => fn () => LookupValue::query()->create(['group' => 'titles', 'key' => 'probe', 'label' => 'Probe', 'sort' => 999])->id,
            'profile.photo' => fn () => $this->actor->id,
            'notifications' => function (): string {
                $this->actor->notify(new PortalNotification(PortalNotification::INQUIRY_ASSIGNED, 'Probe', 'Probe notification', route('dashboard')));

                return (string) $this->actor->notifications()->firstOrFail()->id;
            },
        ];
    }
}
