<?php

use App\Enums\BookingStage;
use App\Enums\InquiryStatus;
use App\Models\AgentTarget;
use App\Models\Booking;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\Payroll\PayrollService;
use App\Services\Performance\DashboardService;
use App\Services\Performance\PerformanceService;
use App\Services\Performance\TargetService;
use App\Support\Settings;
use Illuminate\Support\Carbon;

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

    actingAsRole('creator');
    $this->get(route('sales.performance.index'))->assertSee('Team Member')->assertSee('Outsider');
})->group('PRF-04');

test('board figures: bookings, conversion, sale, profit and margin', function () {
    $agent = userWithRole('agent');
    $inquiries = collect(range(1, 4))->map(fn ($i) => Inquiry::query()->create(['name' => "Lead {$i}", 'status' => InquiryStatus::Intake, 'assigned_to' => $agent->id]));
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['sale_price' => '800.00', 'profit' => '150.00', 'inquiry_id' => $inquiries[0]->id, 'issued_at' => now()]);
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Clear)->create(['sale_price' => '200.00', 'profit' => '50.00', 'issued_at' => now()]);
    Booking::factory()->ownedBy($agent)->create(['sale_price' => '999.00', 'profit' => '99.00']); // still in Booking: it counts as a booking but has earned nothing yet

    $service = app(PerformanceService::class);
    [$from, $to] = $service->range('month');
    $row = $service->figures($agent, $from, $to);

    expect($row['bookings'])->toBe(3)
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
        Booking::factory()->ownedBy(userWithRole('agent', ['name' => $name]))->stage(BookingStage::Issued)->create(['sale_price' => '900.00', 'profit' => $profit, 'issued_at' => now()]);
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

test('a file counts as a booking in the month it was made and its profit in the month it was issued', function () {
    $this->travelTo(Carbon::parse('2026-04-10 12:00:00', company_tz()));
    $agent = userWithRole('agent');
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create([
        'profit' => '150.00', 'created_at' => '2026-03-20 12:00:00', 'issued_at' => '2026-04-02 12:00:00',
    ]);
    $service = app(PerformanceService::class);
    $targets = app(TargetService::class);

    $april = $service->figures($agent, ...$service->range('month'));
    $march = $service->figures($agent, ...$service->range('last_month'));
    expect($april['bookings'])->toBe(0)->and($april['profit'])->toBe('150.00')
        ->and($march['bookings'])->toBe(1)->and($march['profit'])->toBe('0.00')
        ->and($targets->progress($agent)['bookings'])->toBe(0)->and($targets->progress($agent)['profit'])->toBe('150.00')
        ->and($service->graph($agent, '6months', 'bookings')['values'])->toBe([0.0, 0.0, 0.0, 0.0, 1.0, 0.0])
        ->and($service->graph($agent, '6months', 'profit')['values'])->toBe([0.0, 0.0, 0.0, 0.0, 0.0, 150.0]);
})->group('PRF-01', 'GRF-02', 'TGT-05');

test('the dashboard counts a booking in its booking month and takes its profit in the issue month', function () {
    $this->travelTo(Carbon::parse('2026-12-16 12:00:00', company_tz()));
    $agent = userWithRole('agent');
    // Made in December and issued in December.
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['sale_price' => '149.00', 'profit' => '10.00', 'created_at' => '2026-12-03 10:00:00', 'issued_at' => '2026-12-04 10:00:00']);
    // Made in November, issued in December: its profit is December's, it is not a December booking.
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Clear)->create(['sale_price' => '1059.00', 'profit' => '51.21', 'created_at' => '2026-11-20 10:00:00', 'issued_at' => '2026-12-05 10:00:00']);
    // Made in December and still in Booking: a December booking too, with no profit yet.
    Booking::factory()->ownedBy($agent)->create(['sale_price' => '679.00', 'profit' => '5.00', 'created_at' => '2026-12-09 10:00:00']);
    $dashboard = app(DashboardService::class);

    expect($dashboard->sales($agent)['count'])->toBe(2)
        ->and($dashboard->sales($agent)['profit'])->toBe('61.21')
        ->and($dashboard->tiles($agent)['bookings']['value'])->toBe(2)
        ->and(app(TargetService::class)->progress($agent)['bookings'])->toBe(2)
        ->and(app(PerformanceService::class)->figures($agent, ...app(PerformanceService::class)->range('month'))['bookings'])->toBe(2)
        ->and(app(TargetService::class)->progress($agent)['profit'])->toBe('61.21');
})->group('NAV-07', 'TGT-03');

test('moving a file back to Booking clears its issue date and issuing it again sets it', function () {
    $this->travelTo(Carbon::parse('2026-12-03 12:00:00', company_tz()));
    $leader = actingAsRole('team-leader');
    $agent = userWithRole('agent', ['reports_to_id' => $leader->id]);
    $booking = Booking::factory()->ownedBy($agent)->create(['profit' => '150.00']);
    $url = route('sales.bookings.stage', $booking->id);

    $this->post($url, ['stage' => 'issued'])->assertSessionHasNoErrors();
    expect($booking->fresh()->issued_at->equalTo(Carbon::parse('2026-12-03 12:00:00', company_tz())))->toBeTrue();
    expect(app(TargetService::class)->progress($agent)['profit'])->toBe('150.00');

    $this->post($url, ['stage' => 'booking'])->assertSessionHasNoErrors();
    expect($booking->fresh()->issued_at)->toBeNull();
    expect(app(TargetService::class)->progress($agent)['profit'])->toBe('0.00')->and(app(TargetService::class)->progress($agent)['bookings'])->toBe(1);

    $this->travelTo(Carbon::parse('2026-12-08 09:00:00', company_tz()));
    $this->flushSession();
    $this->actingAs($leader); // five days later the idle sign-out would have ended the session
    $this->post($url, ['stage' => 'issued'])->assertSessionHasNoErrors();
    expect($booking->fresh()->issued_at->equalTo(Carbon::parse('2026-12-08 09:00:00', company_tz())))->toBeTrue();
    expect(app(TargetService::class)->progress($agent)['profit'])->toBe('150.00')->and(app(TargetService::class)->progress($agent)['bookings'])->toBe(1);
})->group('TGT-03', 'BKG-19');

test('top destinations count one airport once, however it was typed', function () {
    $user = userWithRole('creator');
    foreach (['Lagos (LOS), Nigeria', 'Lagos (LOS), Nigeria', 'LAGOS(LOS),NIGERIA', 'Lagos LOS', 'Lagos', 'ACCRA (ACC),GHANA', 'Accra ACC', 'KGL-KIGALI'] as $destination) {
        Booking::factory()->ownedBy($user)->stage(BookingStage::Issued)->create(['destination' => $destination, 'issued_at' => now()]);
    }

    expect(app(DashboardService::class)->topDestinations($user))->toBe([
        ['destination' => 'Lagos (LOS), Nigeria', 'count' => 5],
        ['destination' => 'Accra ACC', 'count' => 2],
        ['destination' => 'KGL-KIGALI', 'count' => 1],
    ]);
})->group('NAV-09');

test('charts show no figures for days that have not happened or did not exist', function () {
    $this->travelTo(Carbon::parse('2026-12-10 12:00:00', company_tz()));
    $user = userWithRole('creator');
    Booking::factory()->ownedBy($user)->stage(BookingStage::Issued)->create(['profit' => '150.00', 'issued_at' => now()]);

    $graph = app(PerformanceService::class)->graph($user, 'month', 'profit')['values'];
    expect($graph)->toHaveCount(31)->and($graph[9])->toBe(150.0)->and($graph[10])->toBeNull()->and($graph[30])->toBeNull();

    $trend = app(DashboardService::class)->trend($user);
    expect($trend['current'])->toHaveCount(10)->and($trend['previous'][29])->toBe(0.0)->and($trend['previous'][30])->toBeNull(); // November has 30 days
})->group('GRF-01', 'NAV-07');

test('the targets page shows the bookings target beside the profit target', function () {
    $agent = userWithRole('agent', ['name' => 'Both Targets']);
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => company_today()->startOfMonth()->toDateString(), 'target_profit_gbp' => '600.00', 'target_bookings' => 8]);
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['profit' => '150.00', 'issued_at' => now()]);

    actingAsRole('creator');
    $this->get(route('sales.targets.index'))->assertOk()
        ->assertSeeInOrder(['Both Targets', '8 bookings', 'GBP 600.00', '1 booking', 'GBP 150.00', '7 bookings', 'GBP 450.00', '12.5%', '25%']);
})->group('TGT-02', 'TGT-03');

test('the target line uses the target in force in each month', function () {
    $agent = userWithRole('agent');
    $start = company_today()->startOfMonth();
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => $start->copy()->subMonths(5)->toDateString(), 'target_profit_gbp' => '1000.00']);
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => $start->copy()->subMonths(2)->toDateString(), 'target_profit_gbp' => '1500.00']);

    $graph = app(PerformanceService::class)->graph($agent, '6months', 'profit');

    expect($graph['target'])->toBe([1000.0, 1000.0, 1000.0, 1500.0, 1500.0, 1500.0]);
})->group('GRF-03', 'TGT-01');

test('the creator sets targets, agents cannot, and a change keeps the history', function () {
    $agent = userWithRole('agent');

    $this->actingAs(userWithRole('agent'));
    $this->assertDenied($this->post(route('sales.targets.store'), ['user_id' => $agent->id, 'effective_from' => company_today()->format('Y-m'), 'target_profit_gbp' => '500']));

    actingAsRole('creator');
    $this->post(route('sales.targets.store'), ['user_id' => $agent->id, 'effective_from' => company_today()->format('Y-m'), 'target_profit_gbp' => '500'])->assertSessionHasNoErrors();
    $this->post(route('sales.targets.store'), ['user_id' => $agent->id, 'effective_from' => company_today()->format('Y-m'), 'target_profit_gbp' => '700'])->assertSessionHasNoErrors();
    $this->post(route('sales.targets.store'), ['user_id' => $agent->id, 'effective_from' => company_today()->format('Y-m')])->assertSessionHasErrors('target_profit_gbp');

    expect(AgentTarget::query()->where('user_id', $agent->id)->count())->toBe(2)
        ->and(app(TargetService::class)->inForce($agent->id, company_today())->target_profit_gbp)->toBe('700.00');
    $this->assertDatabaseHas('audit_logs', ['event' => 'created', 'auditable_type' => (new AgentTarget)->getMorphClass()]);
})->group('TGT-02', 'TGT-04');

test('a cleared file keeps counting for the month it was issued, not the month it was cleared', function () {
    $this->travelTo(Carbon::parse('2026-03-20 12:00:00', company_tz()));
    $leader = actingAsRole('team-leader');
    $agent = userWithRole('agent', ['reports_to_id' => $leader->id]);
    $booking = Booking::factory()->ownedBy($agent)->create(['profit' => '150.00']);
    $url = route('sales.bookings.stage', $booking->id);
    $targets = app(TargetService::class);

    $this->post($url, ['stage' => 'issued'])->assertSessionHasNoErrors();
    $this->travelTo(Carbon::parse('2026-04-05 12:00:00', company_tz()));
    $this->post($url, ['stage' => 'clear'])->assertSessionHasNoErrors();

    $march = $targets->progress($agent, Carbon::parse('2026-03-01', company_tz()));
    $april = $targets->progress($agent, Carbon::parse('2026-04-01', company_tz()));
    expect($march['profit'])->toBe('150.00')->and($march['bookings'])->toBe(1)
        ->and($april['profit'])->toBe('0.00')->and($april['bookings'])->toBe(0)
        ->and(app(PayrollService::class)->monthProfit($agent, 2026, 3))->toBe('150.00');
})->group('TGT-03', 'BKG-19');

test('the target strip shows target, achieved, remaining and progress', function () {
    $agent = actingAsRole('agent');
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => company_today()->startOfMonth()->toDateString(), 'target_profit_gbp' => '600.00']);
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['profit' => '150.00', 'issued_at' => now()]);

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
        ->assertSee('Payment Sources')->assertSee('New Bookings')->assertSee('Due-date alerts')->assertSee('Recent Bookings')
        ->assertSee('Flight Reminders')->assertSee('Top Destinations')->assertSee('Lahore')->assertSee('Follow-ups')
        ->assertSee('Users')->assertSee('Roles')->assertSee('Departments')->assertSee('Designations');
})->group('NAV-05', 'NAV-06', 'NAV-08', 'NAV-09', 'NAV-10', 'NAV-11');

test('dashboard widgets only count the user\'s own bookings for an agent', function () {
    $agent = actingAsRole('agent');
    Booking::factory()->ownedBy($agent)->create(['customer_name' => 'My Today Customer']);
    Booking::factory()->ownedBy(userWithRole('agent'))->create(['customer_name' => 'Hidden Customer']);

    $this->get(route('dashboard'))->assertOk()->assertSee('My Today Customer')->assertDontSee('Hidden Customer')->assertDontSee('Designations');
})->group('NAV-06', 'SEC-08');

test('the due-date alerts list who is overdue, due today and due soon, above the flights', function () {
    actingAsRole('creator');
    $file = fn (string $name, int $days) => Booking::factory()->create([
        'customer_name' => $name, 'sale_price' => '900.00', 'received_total' => '500.00', 'remaining' => '400.00',
        'due_date' => company_today()->addDays($days)->toDateString(), 'phone' => '07000 111222',
    ]);
    $file('Late Payer', -3);
    $file('Today Payer', 0);
    $file('Soon Payer', 4);
    $file('Far Payer', 30);

    $alerts = app(DashboardService::class)->dueAlerts(auth()->user());

    expect(collect($alerts['groups'])->mapWithKeys(fn (array $group) => [$group['key'] => $group['bookings']->pluck('customer_name')->all()])->all())
        ->toBe(['overdue' => ['Late Payer'], 'today' => ['Today Payer'], 'upcoming' => ['Soon Payer']])
        ->and($alerts['count'])->toBe(2);

    $this->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['Due-date alerts', 'Late Payer', '07000 111222', 'Today Payer', 'Soon Payer', 'Upcoming Flights', 'Booking Pipeline'])
        ->assertDontSee('Far Payer</strong>', false);
})->group('NAV-09');

test('the target strip shows the bookings target and the profit target together', function () {
    $agent = actingAsRole('agent');
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => company_today()->startOfMonth()->toDateString(), 'target_profit_gbp' => '600.00', 'target_bookings' => 8]);
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['profit' => '150.00', 'issued_at' => now()]);

    $this->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['Bookings target', '8 bookings', '1 booking', '7 bookings', 'Profit target', 'GBP 600.00', 'GBP 150.00', 'GBP 450.00']);
})->group('TGT-03');

test('the update puts back the issue date that clearing a file had overwritten', function () {
    $agent = userWithRole('agent');
    $cleared = Booking::factory()->ownedBy($agent)->stage(BookingStage::Clear)->create(['issued_at' => '2026-04-05 12:00:00']);
    $cleared->stageLogs()->create(['from_stage' => BookingStage::Booking, 'to_stage' => BookingStage::Issued, 'user_id' => $agent->id])
        ->forceFill(['created_at' => '2026-03-20 12:00:00'])->saveQuietly();
    $imported = Booking::factory()->ownedBy($agent)->stage(BookingStage::Clear)->create(['issued_at' => '2026-02-01 09:00:00']);
    $backInBooking = Booking::factory()->ownedBy($agent)->create(['issued_at' => '2026-04-05 12:00:00']);

    (require database_path('migrations/2026_12_15_015105_restore_issue_dates_from_stage_log.php'))->up();

    expect($cleared->fresh()->issued_at->toDateTimeString())->toBe('2026-03-20 12:00:00')
        ->and($imported->fresh()->issued_at->toDateTimeString())->toBe('2026-02-01 09:00:00')
        ->and($backInBooking->fresh()->issued_at)->toBeNull();
})->group('TGT-05');
