<?php

use App\Models\AgentTarget;
use App\Models\Booking;
use App\Models\Inquiry;
use App\Models\Leave;
use App\Models\Penalty;
use App\Models\Salary;
use App\Models\User;

/*
| ROL-13: a Team Manager works with the people under them (user form > Manager).
*/

/**
 * A signed-in Team Manager with one person in their team and one person outside it.
 *
 * @return array{0: User, 1: User, 2: User}
 */
function managerWithTeam(): array
{
    $manager = actingAsRole('team-manager', ['name' => 'Mona Manager']);
    $member = User::factory()->role('agent')->reportsTo($manager)->create(['name' => 'Tariq Member']);
    $outsider = userWithRole('agent', ['name' => 'Olga Outsider']);

    return [$manager, $member, $outsider];
}

test('the user form puts a person under a manager, and the users list shows and filters by manager', function () {
    actingAsRole('creator');
    $manager = userWithRole('team-manager', ['name' => 'Mona Manager']);
    $agent = userWithRole('agent', ['name' => 'Tariq Member']);
    userWithRole('agent', ['name' => 'Olga Outsider']);

    $this->get(route('people.users.edit', $agent->id))->assertOk()
        ->assertSee('Manager')
        ->assertSee('Mona Manager (Team Manager)')
        ->assertDontSee('Olga Outsider (Agent)');

    $this->put(route('people.users.update', $agent->id), [
        'name' => $agent->name, 'email' => $agent->email, 'password' => '', 'role_id' => $agent->role_id, 'reports_to_id' => $manager->id, 'is_active' => '1',
        'basic_salary' => '52000', 'security_amount' => '2000', 'holiday_days' => '12', 'shift_start' => '09:00', 'shift_end' => '18:00',
    ])->assertSessionHasNoErrors();
    expect($agent->fresh()->reports_to_id)->toBe($manager->id);

    $this->get(route('people.users.index', ['manager' => $manager->id]))->assertOk()
        ->assertSee('Tariq Member')->assertDontSee('Olga Outsider');
})->group('ROL-13', 'ROL-03');

test('a manager sees the bookings, inquiries, salary slips, leaves and fines of their team only', function () {
    [, $member, $outsider] = managerWithTeam();

    Booking::factory()->ownedBy($member)->create(['customer_name' => 'Team Customer']);
    Booking::factory()->ownedBy($outsider)->create(['customer_name' => 'Outside Customer']);
    Inquiry::factory()->create(['name' => 'Team Lead', 'assigned_to' => $member->id]);
    Inquiry::factory()->create(['name' => 'Outside Lead', 'assigned_to' => $outsider->id]);
    Leave::factory()->create(['user_id' => $member->id, 'reason' => 'Team member wedding']);
    Leave::factory()->create(['user_id' => $outsider->id, 'reason' => 'Outsider holiday']);
    Penalty::factory()->create(['user_id' => $member->id, 'reason' => 'Team member late']);
    Penalty::factory()->create(['user_id' => $outsider->id, 'reason' => 'Outsider late']);
    $teamSlip = Salary::factory()->create(['user_id' => $member->id]);
    $outsideSlip = Salary::factory()->create(['user_id' => $outsider->id]);

    $this->get(route('sales.bookings.index'))->assertOk()->assertSee('Team Customer')->assertDontSee('Outside Customer');
    $this->get(route('sales.inquiries.index'))->assertOk()->assertSee('Team Lead')->assertDontSee('Outside Lead');
    $this->get(route('people.leaves.index'))->assertOk()->assertSee('Tariq Member')->assertDontSee('Olga Outsider');
    $this->get(route('people.penalties.index'))->assertOk()->assertSee('Team member late')->assertDontSee('Outsider late');
    $this->get(route('people.salaries.index'))->assertOk()->assertSee('Tariq Member')->assertDontSee('Olga Outsider');
    $this->get(route('people.salaries.show', $teamSlip->id))->assertOk();
    $this->assertDenied($this->get(route('people.salaries.show', $outsideSlip->id)));
    $this->get(route('people.team-salary.index'))->assertOk()->assertSee('Tariq Member')->assertDontSee('Olga Outsider');
})->group('ROL-13', 'ROL-02');

test('a manager adds fines for their team only, never company penalties', function () {
    [$manager, $member, $outsider] = managerWithTeam();
    $fine = fn (User $person) => ['applies_to' => 'agent', 'user_id' => $person->id, 'amount' => '500', 'currency' => 'PKR', 'penalty_date' => company_today()->toDateString(), 'reason' => 'Late'];

    $this->get(route('people.penalties.index'))->assertOk()->assertSee('Agent penalty')->assertDontSee('Company penalty');
    $this->get(route('people.penalties.create'))->assertOk()
        ->assertSee('Tariq Member')->assertDontSee('Olga Outsider')->assertDontSee('name="booking_id"', false);

    $this->post(route('people.penalties.store'), $fine($member))->assertRedirect(route('people.penalties.index'));
    $this->assertDenied($this->post(route('people.penalties.store'), $fine($outsider)));
    $this->assertDenied($this->post(route('people.penalties.store'), $fine($manager)));
    $this->assertDenied($this->post(route('people.penalties.store'), [
        'applies_to' => 'company', 'amount' => '75', 'currency' => 'GBP', 'penalty_date' => company_today()->toDateString(),
        'booking_id' => Booking::factory()->ownedBy($member)->create()->id,
    ]));

    expect(Penalty::query()->pluck('user_id')->all())->toBe([$member->id]);
})->group('ROL-13');

test('a manager books and decides leave for their team only', function () {
    [, $member, $outsider] = managerWithTeam();
    $days = ['from_date' => now()->addWeeks(2)->startOfWeek()->toDateString(), 'to_date' => now()->addWeeks(2)->startOfWeek()->addDay()->toDateString(), 'reason' => 'Family'];

    $this->post(route('people.leaves.store'), ['user_id' => $member->id, ...$days])->assertRedirect(route('people.leaves.index'));
    $this->assertDenied($this->post(route('people.leaves.store'), ['user_id' => $outsider->id, ...$days]));

    expect(Leave::query()->where('user_id', $member->id)->count())->toBe(1)
        ->and(Leave::query()->where('user_id', $outsider->id)->count())->toBe(0);
})->group('ROL-13');

test('a manager sets targets for their team only, not for themselves', function () {
    [$manager, $member, $outsider] = managerWithTeam();
    $target = fn (User $person) => ['user_id' => $person->id, 'effective_from' => company_today()->format('Y-m'), 'target_profit_gbp' => '1500'];

    $this->get(route('sales.targets.create'))->assertOk()->assertSee('Tariq Member')->assertDontSee('Olga Outsider')->assertDontSee('Mona Manager</option>', false);

    $this->post(route('sales.targets.store'), $target($member))->assertSessionHasNoErrors()->assertRedirect(route('sales.targets.index'));
    $this->assertDenied($this->post(route('sales.targets.store'), $target($outsider)));
    $this->assertDenied($this->post(route('sales.targets.store'), $target($manager)));

    expect(AgentTarget::query()->pluck('user_id')->all())->toBe([$member->id]);
})->group('ROL-13', 'TGT-02');
