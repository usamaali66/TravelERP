<?php

use App\Enums\InquiryStatus;
use App\Models\AgentTarget;
use App\Models\Booking;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\Performance\PerformanceService;
use App\Services\Performance\TargetService;
use App\Support\Settings;

/*
| Performance board, conversions, graphs and targets (section 12). Visibility is the key rule.
*/

test('an agent sees only their own row and cannot open another agent', function () {
    $agent = actingAsRole('agent', ['name' => 'Agent Me']);
    $other = userWithRole('agent', ['name' => 'Agent Other']);
    Booking::factory()->ownedBy($agent)->create();
    Booking::factory()->ownedBy($other)->create();

    $this->get(route('sales.performance.index'))->assertOk()->assertSee('Agent Me')->assertDontSee('Agent Other')->assertSee('You see your own numbers only');
    $this->assertDenied($this->get(route('sales.performance.agent', $other->id)));
    $this->getJson(route('sales.performance.graph', ['agent' => $other->id]))->assertForbidden();
    $this->getJson(route('sales.performance.graph'))->assertOk()->assertJsonPath('datasets.0.label', 'Agent Me');
})->group('PRF-04', 'GRF-04', 'SEC-08');

test('a team leader sees their team only and a manager sees all agents', function () {
    $leader = userWithRole('team-leader', ['name' => 'Leader']);
    $member = User::factory()->reportsTo($leader)->create(['name' => 'Team Member']);
    $outsider = userWithRole('agent', ['name' => 'Outsider']);
    Booking::factory()->ownedBy($member)->create();
    Booking::factory()->ownedBy($outsider)->create();

    $this->actingAs($leader);
    $this->get(route('sales.performance.index'))->assertSee('Team Member')->assertDontSee('Outsider');

    $this->actingAs(userWithRole('team-manager'));
    $this->get(route('sales.performance.index'))->assertSee('Team Member')->assertSee('Outsider');
})->group('PRF-04');

test('board figures: bookings, conversion, sale, profit and margin', function () {
    $agent = userWithRole('agent');
    $inquiries = collect(range(1, 4))->map(fn ($i) => Inquiry::query()->create(['name' => "Lead {$i}", 'status' => InquiryStatus::New, 'assigned_to' => $agent->id]));
    Booking::factory()->ownedBy($agent)->create(['sale_price' => '800.00', 'profit' => '150.00', 'inquiry_id' => $inquiries[0]->id]);
    Booking::factory()->ownedBy($agent)->create(['sale_price' => '200.00', 'profit' => '50.00']);

    $service = app(PerformanceService::class);
    [$from, $to] = $service->range('month');
    $row = $service->figures($agent, $from, $to);

    expect($row['bookings'])->toBe(2)
        ->and($row['inquiries'])->toBe(4)
        ->and($row['converted'])->toBe(1)
        ->and($row['conversion'])->toBe(25.0)
        ->and($row['sale'])->toBe('1000.00')
        ->and($row['profit'])->toBe('200.00')
        ->and($row['margin'])->toBe(20.0);
})->group('PRF-01', 'PRF-02');

test('the board sorts by any column and highlights the top and bottom performers from the settings', function () {
    Settings::set('top_performers_count', 1);
    foreach (['Ann' => '100.00', 'Ben' => '400.00', 'Cal' => '300.00', 'Dee' => '200.00'] as $name => $profit) {
        Booking::factory()->ownedBy(userWithRole('agent', ['name' => $name]))->create(['sale_price' => '900.00', 'profit' => $profit]);
    }
    $agents = User::query()->whereIn('name', ['Ann', 'Ben', 'Cal', 'Dee'])->get();
    $service = app(PerformanceService::class);
    [$from, $to] = $service->range('month');

    $byProfit = collect($service->board($agents, $from, $to));
    expect($byProfit->pluck('name')->all())->toBe(['Ben', 'Cal', 'Dee', 'Ann'])
        ->and($byProfit->firstWhere('name', 'Ben')['top'])->toBeTrue()
        ->and($byProfit->firstWhere('name', 'Ann')['bottom'])->toBeTrue()
        ->and($byProfit->where('top', true)->count())->toBe(1)
        ->and($byProfit->where('bottom', true)->count())->toBe(1);

    $byName = collect($service->board($agents, $from, $to, 'name', 'asc'));
    expect($byName->pluck('name')->all())->toBe(['Ann', 'Ben', 'Cal', 'Dee'])
        ->and($byName->firstWhere('name', 'Ben')['rank'])->toBe(1);

    Settings::set('top_performers_count', 2);
    expect(collect($service->board($agents, $from, $to))->where('top', true)->count())->toBe(2);

    actingAsRole('creator');
    $this->get(route('sales.performance.index', ['sort' => 'name', 'dir' => 'asc']))->assertOk()->assertSeeInOrder(['Ann', 'Ben', 'Cal', 'Dee']);
})->group('PRF-03');

test('the graph has one point per day for a month and one per month for 6 months and a year', function () {
    $agent = userWithRole('agent');
    $service = app(PerformanceService::class);

    expect(count($service->graph($agent, 'month', 'profit')['labels']))->toBe(company_today()->daysInMonth)
        ->and(count($service->graph($agent, '6months', 'profit')['labels']))->toBe(6)
        ->and(count($service->graph($agent, 'year', 'bookings')['labels']))->toBe(12);
})->group('GRF-01', 'GRF-02');

test('the target line uses the target in force in each month', function () {
    $agent = userWithRole('agent');
    $start = company_today()->startOfMonth();
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => $start->copy()->subMonths(5)->toDateString(), 'target_profit_gbp' => '1000.00']);
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => $start->copy()->subMonths(2)->toDateString(), 'target_profit_gbp' => '1500.00']);

    $graph = app(PerformanceService::class)->graph($agent, '6months', 'profit');

    expect($graph['target'])->toBe([1000.0, 1000.0, 1000.0, 1500.0, 1500.0, 1500.0]);
})->group('GRF-03', 'TGT-01');

test('only the creator sets targets and a change keeps the history', function () {
    $agent = userWithRole('agent');

    $this->actingAs(userWithRole('team-manager'));
    $this->assertDenied($this->post(route('sales.targets.store'), ['user_id' => $agent->id, 'effective_from' => company_today()->format('Y-m'), 'target_profit_gbp' => '500']));

    actingAsRole('creator');
    $this->post(route('sales.targets.store'), ['user_id' => $agent->id, 'effective_from' => company_today()->format('Y-m'), 'target_profit_gbp' => '500'])->assertSessionHasNoErrors();
    $this->post(route('sales.targets.store'), ['user_id' => $agent->id, 'effective_from' => company_today()->format('Y-m'), 'target_profit_gbp' => '700'])->assertSessionHasNoErrors();
    $this->post(route('sales.targets.store'), ['user_id' => $agent->id, 'effective_from' => company_today()->format('Y-m')])->assertSessionHasErrors('target_profit_gbp');

    expect(AgentTarget::query()->where('user_id', $agent->id)->count())->toBe(2)
        ->and(app(TargetService::class)->inForce($agent->id, company_today())->target_profit_gbp)->toBe('700.00');
    $this->assertDatabaseHas('audit_logs', ['event' => 'created', 'auditable_type' => (new AgentTarget)->getMorphClass()]);
})->group('TGT-02', 'TGT-04');

test('the target strip shows target, achieved, remaining and progress', function () {
    $agent = actingAsRole('agent');
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => company_today()->startOfMonth()->toDateString(), 'target_profit_gbp' => '600.00']);
    Booking::factory()->ownedBy($agent)->create(['profit' => '150.00']);

    $progress = app(TargetService::class)->progress($agent);
    expect($progress['profit'])->toBe('150.00')->and($progress['remaining_profit'])->toBe('450.00')->and($progress['percent'])->toBe(25.0);

    $this->get(route('dashboard'))->assertOk()->assertSee('GBP 600.00')->assertSee('GBP 450.00');
    $this->get(route('sales.bookings.index'))->assertOk()->assertSee('Achieved this month');
})->group('TGT-03', 'NAV-07');

test('the dashboard shows every widget for the creator', function () {
    actingAsRole('creator');
    Booking::factory()->departingInDays(2)->create(['destination' => 'Lahore']);

    $this->get(route('dashboard'))->assertOk()
        ->assertSee('Total Sales')->assertSee('Profit Trend')->assertSee('Booking Pipeline')->assertSee('Upcoming Flights')
        ->assertSee('Payment Sources')->assertSee("Today's Booking", false)->assertSee('Due-date alerts')->assertSee('Recent Bookings')
        ->assertSee('Flight Reminders')->assertSee('Top Destinations')->assertSee('Lahore')->assertSee('Follow-ups')
        ->assertSee('Users')->assertSee('Roles')->assertSee('Departments')->assertSee('Designations');
})->group('NAV-05', 'NAV-06', 'NAV-08', 'NAV-09', 'NAV-10', 'NAV-11');

test('dashboard widgets only count the user\'s own bookings for an agent', function () {
    $agent = actingAsRole('agent');
    Booking::factory()->ownedBy($agent)->create(['customer_name' => 'My Today Customer']);
    Booking::factory()->ownedBy(userWithRole('agent'))->create(['customer_name' => 'Hidden Customer']);

    $this->get(route('dashboard'))->assertOk()->assertSee('My Today Customer')->assertDontSee('Hidden Customer')->assertDontSee('Designations');
})->group('NAV-06', 'SEC-08');
