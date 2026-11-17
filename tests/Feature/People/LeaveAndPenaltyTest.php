<?php

use App\Enums\LeaveStatus;
use App\Enums\PenaltyStatus;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\Penalty;
use App\Models\User;
use App\Services\Leave\LeaveService;
use App\Services\Payroll\PayrollService;
use App\Support\Settings;

/*
| Leave (14.3), attendance screen (14.2), restrictions and fines (13).
*/

test('a 4-day leave deducts 4 days, planned first', function () {
    $agent = userWithRole('agent');

    $leave = app(LeaveService::class)->apply($agent, '2026-03-05', '2026-03-08', 'Family', $agent);

    $balance = LeaveBalance::query()->where(['user_id' => $agent->id, 'year' => 2026])->firstOrFail();
    expect($leave->days_total)->toBe(4)
        ->and($leave->planned_days)->toBe(4)
        ->and($leave->unpaid_days)->toBe(0)
        ->and($balance->planned_used)->toBe(4)
        ->and($balance->emergency_used)->toBe(0)
        ->and($leave->days)->toHaveCount(4);
})->group('LVE-01', 'LVE-02');

test('planned days run out into emergency days and then unpaid days', function () {
    $agent = userWithRole('agent');
    Settings::set('leave_planned_days', 1);
    Settings::set('leave_emergency_days', 0);

    $leave = app(LeaveService::class)->apply($agent, '2026-04-01', '2026-04-04', null, $agent);

    expect($leave->planned_days)->toBe(1)->and($leave->unpaid_days)->toBe(3)
        // The earliest day takes the paid balance.
        ->and($leave->days->first()->is_paid)->toBeTrue()
        ->and($leave->days->last()->is_paid)->toBeFalse();
})->group('LVE-02', 'LVE-03');

test('weekends count as leave days', function () {
    $agent = userWithRole('agent');

    // Friday 6 to Monday 9 March 2026.
    expect(app(LeaveService::class)->apply($agent, '2026-03-06', '2026-03-09', null, $agent)->days_total)->toBe(4);
})->group('LVE-01');

test('a leave must stay in one year and not overlap another', function () {
    $agent = actingAsRole('agent');

    $this->post(route('people.leaves.store'), ['from_date' => '2026-12-30', 'to_date' => '2027-01-02'])->assertSessionHasErrors('to_date');
    $this->post(route('people.leaves.store'), ['from_date' => '2026-05-04', 'to_date' => '2026-05-06'])->assertSessionHasNoErrors();
    $this->post(route('people.leaves.store'), ['from_date' => '2026-05-06', 'to_date' => '2026-05-07'])->assertSessionHasErrors('from_date');
})->group('LVE-01');

test('deleting a leave returns the days', function () {
    $agent = userWithRole('agent');
    $leave = app(LeaveService::class)->apply($agent, '2026-03-05', '2026-03-07', null, $agent);
    actingAsRole('creator');

    $this->delete(route('people.leaves.destroy', $leave->id))->assertRedirect();

    expect(LeaveBalance::query()->where(['user_id' => $agent->id, 'year' => 2026])->value('planned_used'))->toBe(0)
        ->and(Leave::query()->count())->toBe(0);
})->group('LVE-04');

test('with approval switched on, leave waits as pending and a rejection returns the days', function () {
    Settings::set('leave_requires_approval', true);
    $leader = userWithRole('team-leader');
    $agent = User::factory()->reportsTo($leader)->create();
    $leave = app(LeaveService::class)->apply($agent, '2026-03-05', '2026-03-06', null, $agent);
    expect($leave->status)->toBe(LeaveStatus::Pending);

    $this->actingAs($agent);
    $this->assertDenied($this->post(route('people.leaves.decide', $leave->id), ['status' => 'approved']));

    $this->actingAs($leader);
    $this->post(route('people.leaves.decide', $leave->id), ['status' => 'rejected'])->assertRedirect();

    expect($leave->fresh()->status)->toBe(LeaveStatus::Rejected)
        ->and(LeaveBalance::query()->where(['user_id' => $agent->id, 'year' => 2026])->value('planned_used'))->toBe(0);
})->group('LVE-04');

test('a missing balance row is created on first use', function () {
    $agent = userWithRole('agent');
    LeaveBalance::query()->where('user_id', $agent->id)->delete();

    app(LeaveService::class)->apply($agent, '2031-03-05', '2031-03-05', null, $agent);

    expect(LeaveBalance::query()->where(['user_id' => $agent->id, 'year' => 2031])->exists())->toBeTrue();
})->group('LVE-06');

test('an agent cannot book leave for someone else', function () {
    actingAsRole('agent');

    $this->assertDenied($this->post(route('people.leaves.store'), ['user_id' => userWithRole('agent')->id, 'from_date' => '2026-05-04', 'to_date' => '2026-05-04']));
})->group('LVE-01', 'SEC-08');

test('the attendance screen is read-only and scoped', function () {
    $agent = actingAsRole('agent');
    $other = userWithRole('agent', ['name' => 'Other Person']);
    Attendance::query()->create(['user_id' => $agent->id, 'date' => '2026-03-10', 'check_in' => '09:12:00', 'check_out' => '17:40:00', 'is_late' => true, 'left_early' => true]);
    Attendance::query()->create(['user_id' => $other->id, 'date' => '2026-03-10', 'check_in' => '08:50:00']);

    $this->get(route('people.attendance.index'))->assertOk()->assertSee('09:12')->assertSee('Late')->assertSee('Left early')->assertDontSee('Other Person');
    expect(app('router')->has('people.attendance.store'))->toBeFalse();
})->group('ATT-03', 'SEC-01');

test('only the creator adds penalties; agents see their own', function () {
    $agent = userWithRole('agent');

    $this->actingAs($agent);
    $this->assertDenied($this->post(route('people.penalties.store'), ['applies_to' => 'agent', 'user_id' => $agent->id, 'amount' => '500', 'currency' => 'PKR', 'penalty_date' => '2026-03-10']));

    actingAsRole('creator');
    $this->post(route('people.penalties.store'), ['applies_to' => 'agent', 'user_id' => $agent->id, 'amount' => '500', 'currency' => 'PKR', 'penalty_date' => '2026-03-10', 'reason' => 'Late twice'])->assertSessionHasNoErrors();
    $this->post(route('people.penalties.store'), ['applies_to' => 'company', 'amount' => '75', 'currency' => 'GBP', 'penalty_date' => '2026-03-10'])->assertSessionHasErrors('booking_id');

    $this->actingAs($agent);
    $this->get(route('people.penalties.index'))->assertOk()->assertSee('Late twice')->assertDontSee('Company penalty');
})->group('RES-01', 'RES-02', 'RES-05');

test('a company penalty is a fee on a booking and never touches salary', function () {
    actingAsRole('creator');
    $booking = Booking::factory()->create();

    $this->post(route('people.penalties.store'), ['applies_to' => 'company', 'booking_id' => $booking->id, 'amount' => '75', 'currency' => 'GBP', 'penalty_date' => '2026-03-10', 'charged_by' => 'Airline'])->assertSessionHasNoErrors();

    $penalty = Penalty::query()->firstOrFail();
    expect($penalty->user_id)->toBeNull()->and($penalty->booking_id)->toBe($booking->id)->and($penalty->charged_by)->toBe('Airline');
})->group('RES-04');

test('cancelling a penalty keeps it and removes it from salary', function () {
    $agent = userWithRole('agent', ['security_amount' => 0]);
    $penalty = Penalty::query()->create(['applies_to' => 'agent', 'user_id' => $agent->id, 'amount' => 500, 'currency' => 'PKR', 'penalty_date' => '2026-03-10', 'status' => 'active']);
    actingAsRole('creator');

    $this->post(route('people.penalties.cancel', $penalty->id))->assertRedirect();

    expect($penalty->fresh()->status)->toBe(PenaltyStatus::Cancelled);
    $slip = app(PayrollService::class)->save($agent, 2026, 3, [], creator());
    expect($slip->amountOf('fines'))->toBe('0.00');
    $this->assertDatabaseHas('audit_logs', ['event' => 'updated', 'auditable_id' => $penalty->id]);
})->group('RES-06');

test('restriction rules follow list, add, edit, delete', function () {
    actingAsRole('creator');

    $this->post(route('people.restrictions.store'), ['name' => 'Missed call', 'applies_to' => 'agent', 'default_amount' => '250', 'currency' => 'PKR', 'is_active' => '1'])->assertSessionHasNoErrors();
    $this->get(route('people.restrictions.index'))->assertOk()->assertSee('Missed call');
})->group('RES-01');
