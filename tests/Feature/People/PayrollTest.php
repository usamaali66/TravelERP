<?php

use App\Enums\AdvanceStatus;
use App\Enums\BookingStage;
use App\Models\Advance;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\ExchangeRate;
use App\Models\Penalty;
use App\Models\Salary;
use App\Models\SecurityDeposit;
use App\Models\User;
use App\Services\Leave\LeaveService;
use App\Services\Payroll\PayrollService;
use App\Support\Settings;
use Illuminate\Validation\ValidationException;

/*
| Salary slips (section 15): side effects, one slip per person-month, reversal on delete, views.
*/

function slipFor($user, int $year = 2026, int $month = 3, array $typed = []): Salary
{
    return app(PayrollService::class)->save($user, $year, $month, $typed, creator());
}

test('generating a slip through the screen applies the worked example inputs', function () {
    // The worked example uses the classic rule (every 3 lates cost a day), which applies while the late fine is 0.
    Settings::set('late_fine_amount_pkr', 0);
    $agent = userWithRole('agent', ['basic_salary' => 52000, 'security_amount' => 2000]);
    foreach (range(1, 6) as $day) {
        Attendance::query()->create(['user_id' => $agent->id, 'date' => "2026-03-0{$day}", 'check_in' => '09:20:00', 'is_late' => true]);
    }
    Penalty::query()->create(['applies_to' => 'agent', 'user_id' => $agent->id, 'amount' => 500, 'currency' => 'PKR', 'penalty_date' => '2026-03-15', 'status' => 'active']);
    actingAsRole('creator');

    $this->get(route('people.salaries.create', ['user' => $agent->id, 'month' => '2026-03']))->assertOk()->assertSee('Late arrivals');

    $input = ['user_id' => $agent->id, 'month' => '2026-03', 'working_days' => 26, 'unpaid_days' => 1, 'half_days' => 2, 'lates' => 6, 'commission' => '5000', 'other_bonus' => '1000', 'include_penalties' => '1'];
    $this->post(route('people.salaries.preview'), $input)->assertOk()->assertSee('PKR 47,500');
    $this->post(route('people.salaries.store'), $input)->assertSessionHasNoErrors();

    $salary = Salary::query()->firstOrFail();
    expect($salary->net_pkr)->toBe('47500.00')
        ->and($salary->total_in)->toBe('58000.00')
        ->and($salary->total_out)->toBe('10500.00')
        ->and(Penalty::query()->first()->taken_in_salary_id)->toBe($salary->id);

    $deposit = SecurityDeposit::query()->where('user_id', $agent->id)->firstOrFail();
    expect($deposit->balance)->toBe('2000.00')->and($deposit->months_deducted)->toBe(1);
})->group('SAL-01', 'SAL-02', 'SAL-04', 'RES-03');

test('one slip per employee per month, but other people can have one the same month', function () {
    $first = userWithRole('agent');
    $second = userWithRole('agent');

    slipFor($first);
    slipFor($second);

    expect(fn () => slipFor($first))->toThrow(ValidationException::class);
    expect(Salary::query()->count())->toBe(2);
})->group('SAL-05', 'SEC-04');

test('an advance repayment is taken once per slip and the advance closes at zero', function () {
    $agent = userWithRole('agent');
    $advance = Advance::query()->create(['user_id' => $agent->id, 'amount' => 3000, 'monthly_repayment' => 2000, 'balance_remaining' => 3000, 'given_on' => '2026-01-10', 'status' => 'open']);

    $march = slipFor($agent, 2026, 3);
    expect($advance->fresh()->balance_remaining)->toBe('1000.00')
        ->and($march->amountOf('advance'))->toBe('2000.00')
        ->and($advance->repayments()->count())->toBe(1);

    $april = slipFor($agent, 2026, 4);
    expect($april->amountOf('advance'))->toBe('1000.00')
        ->and($advance->fresh()->balance_remaining)->toBe('0.00')
        ->and($advance->fresh()->status)->toBe(AdvanceStatus::Closed);

    $may = slipFor($agent, 2026, 5);
    expect($may->amountOf('advance'))->toBe('0.00')->and($advance->repayments()->count())->toBe(2);
})->group('SAL-06', 'SEC-03');

test('only one open advance per person', function () {
    actingAsRole('creator');
    $agent = userWithRole('agent');

    $this->post(route('people.advances.store'), ['user_id' => $agent->id, 'amount' => '10000', 'monthly_repayment' => '2000', 'given_on' => '2026-01-01'])->assertSessionHasNoErrors();
    $this->post(route('people.advances.store'), ['user_id' => $agent->id, 'amount' => '5000', 'monthly_repayment' => '1000', 'given_on' => '2026-02-01'])->assertSessionHasErrors('user_id');
    $this->post(route('people.advances.store'), ['user_id' => userWithRole('agent')->id, 'amount' => '1000', 'monthly_repayment' => '2000', 'given_on' => '2026-02-01'])->assertSessionHasErrors('monthly_repayment');
})->group('SAL-06');

test('the profit bonus is offered when the month profit reaches the threshold', function () {
    $agent = userWithRole('agent', ['basic_salary' => 40000, 'security_amount' => 0]);
    // Booked in March, issued later: it counts for March, the month it was booked.
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['profit' => '520.00', 'issued_at' => '2026-04-02 10:00:00'])
        ->forceFill(['created_at' => '2026-03-10 10:00:00'])->saveQuietly();

    $preview = app(PayrollService::class)->preview($agent, 2026, 3, ['add_profit_bonus' => true]);
    expect($preview['profit'])->toBe('520.00')->and($preview['bonus_reached'])->toBeTrue()->and($preview['total_in'])->toBe('50000.00');

    Settings::set('profit_bonus_threshold_gbp', 600);
    $preview = app(PayrollService::class)->preview($agent, 2026, 3, ['add_profit_bonus' => true]);
    expect($preview['bonus_reached'])->toBeFalse()->and($preview['total_in'])->toBe('40000.00');
})->group('SAL-01', 'SAL-03', 'SET-01');

test('unpaid leave days are deducted on the slip', function () {
    $agent = userWithRole('agent', ['basic_salary' => 52000, 'security_amount' => 0]);
    Settings::set('leave_planned_days', 0);
    Settings::set('leave_emergency_days', 0);
    app(LeaveService::class)->apply($agent, '2026-03-09', '2026-03-10', null, $agent);

    $slip = slipFor($agent);

    expect($slip->amountOf('unpaid_leave'))->toBe('4000.00')->and($slip->net_pkr)->toBe('48000.00');
})->group('LVE-05');

test('net GBP uses the PKR rate of the month and is empty when there is none', function () {
    $agent = userWithRole('agent', ['basic_salary' => 50000, 'security_amount' => 0]);

    $withoutRate = slipFor($agent, 2026, 1);
    expect($withoutRate->net_gbp)->toBeNull();

    ExchangeRate::query()->create(['currency_code' => 'PKR', 'rate_to_gbp' => '0.0028', 'effective_date' => '2026-02-01']);
    $withRate = slipFor($agent, 2026, 2);
    expect($withRate->net_gbp)->toBe('140.00');
})->group('MYS-03');

test('deleting a slip reverses every effect so it can be generated again', function () {
    $agent = userWithRole('agent', ['basic_salary' => 52000, 'security_amount' => 2000, 'holiday_days' => 10]);
    $advance = Advance::query()->create(['user_id' => $agent->id, 'amount' => 4000, 'monthly_repayment' => 4000, 'balance_remaining' => 4000, 'given_on' => '2026-01-10', 'status' => 'open']);
    $penalty = Penalty::query()->create(['applies_to' => 'agent', 'user_id' => $agent->id, 'amount' => 300, 'currency' => 'PKR', 'penalty_date' => '2026-03-02', 'status' => 'active']);
    $allowance = $agent->holidayAllowances()->firstOrCreate(['year' => 2026], ['total_days' => 10, 'remaining_days' => 10]);

    $slip = slipFor($agent, 2026, 3, ['holiday_payout_days' => 2]);
    expect($advance->fresh()->status)->toBe(AdvanceStatus::Closed)
        ->and($allowance->fresh()->remaining_days)->toBe('8.00')
        ->and($penalty->fresh()->taken_in_salary_id)->toBe($slip->id);

    actingAsRole('creator');
    $this->get(route('people.salaries.delete', $slip->id))->assertOk()->assertSee('reversed');
    $this->delete(route('people.salaries.destroy', $slip->id))->assertRedirect(route('people.salaries.index'));

    $deposit = SecurityDeposit::query()->where('user_id', $agent->id)->firstOrFail();
    expect(Salary::query()->count())->toBe(0)
        ->and($deposit->balance)->toBe('0.00')
        ->and($deposit->months_deducted)->toBe(0)
        ->and($advance->fresh()->balance_remaining)->toBe('4000.00')
        ->and($advance->fresh()->status)->toBe(AdvanceStatus::Open)
        ->and($allowance->fresh()->remaining_days)->toBe('10.00')
        ->and($penalty->fresh()->taken_in_salary_id)->toBeNull();

    slipFor($agent, 2026, 3);
    expect(Salary::query()->count())->toBe(1);
})->group('SAL-05');

test('saved slips are immutable', function () {
    $slip = slipFor(userWithRole('agent'));

    expect(fn () => $slip->update(['net_pkr' => 1]))->toThrow(LogicException::class);
})->group('SAL-05');

test('paying back a security deposit clears the oldest months first', function () {
    $agent = userWithRole('agent', ['security_amount' => 2000]);
    slipFor($agent, 2026, 1);
    slipFor($agent, 2026, 2);
    $deposit = SecurityDeposit::query()->where('user_id', $agent->id)->firstOrFail();

    actingAsRole('creator');
    $this->put(route('people.securities.update', $deposit->id), ['amount' => '3000'])->assertRedirect();
    $this->put(route('people.securities.update', $deposit->id), ['amount' => '5000'])->assertSessionHasErrors('amount');

    $entries = $deposit->entries()->where('kind', 'deduction')->orderBy('month')->get();
    expect($deposit->fresh()->balance)->toBe('1000.00')
        ->and($deposit->fresh()->paid_total)->toBe('3000.00')
        ->and($entries[0]->is_cleared)->toBeTrue()
        ->and($entries[1]->is_cleared)->toBeFalse()
        ->and($entries[1]->cleared_amount)->toBe('1000.00');
})->group('SAL-01');

test('my salary shows only the user\'s own months and live profit', function () {
    $agent = actingAsRole('agent', ['basic_salary' => 45000]);
    $other = userWithRole('agent');
    $otherSlip = slipFor($other, 2026, 1);
    $booking = Booking::factory()->ownedBy($agent)->create(['profit' => '210.00']);

    $this->get(route('people.my-salary.index'))->assertOk()->assertDontSee('GBP 210.00');
    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'issued'])->assertSessionHasNoErrors();

    $this->get(route('people.my-salary.index'))->assertOk()->assertSee('GBP 210.00')->assertSee('PKR 45,000')->assertSee('Slip not generated yet');
    $this->assertDenied($this->get(route('people.my-salary.show', $otherSlip->id)));
    $this->assertDenied($this->get(route('people.salaries.index')));
})->group('MYS-01', 'MYS-04', 'MYS-05', 'SEC-08');

test('a fine comes off my salary straight away and relief is added back', function () {
    $agent = actingAsRole('agent', ['basic_salary' => 45000, 'security_amount' => 0]);
    $page = fn () => $this->get(route('people.my-salary.index'))->assertOk();
    $page()->assertSee('No fines this month.');

    $fine = Penalty::query()->create(['applies_to' => 'agent', 'user_id' => $agent->id, 'amount' => 500, 'currency' => 'PKR', 'penalty_date' => company_today()->toDateString(), 'status' => 'active', 'reason' => 'Wrong name on ticket']);
    $page()->assertSee('Wrong name on ticket')->assertSee('PKR 44,500');

    $fine->update(['relief_amount' => 200, 'status' => 'relieved']);
    $page()->assertSee('PKR 44,700');
})->group('MYS-06');

test('an agent opens and downloads only their own slip, printed under the original name', function () {
    $agent = actingAsRole('agent', ['name' => 'Sales Name', 'legal_name' => 'Original Person']);
    $slip = slipFor($agent);
    $other = slipFor(userWithRole('agent'));

    $this->get(route('people.my-salary.index'))->assertOk()->assertSee(route('people.my-salary.print', $slip->id), false);
    $this->get(route('people.my-salary.show', $slip->id))->assertOk()->assertSee('Original Person')->assertSee(route('people.my-salary.print', $slip->id), false);
    $this->get(route('people.my-salary.print', $slip->id))->assertOk()
        ->assertHeader('content-type', 'application/pdf')->assertDownload('salary-original-person-2026-03.pdf');
    $this->assertDenied($this->get(route('people.my-salary.print', $other->id)));

    expect(view('pdf.salary', ['salary' => $slip->fresh()])->render())->toContain('Original Person', 'data:image/svg+xml;base64,')->not->toContain('Sales Name')
        ->and($other->employeeName())->toBe($other->user->name);
})->group('MYS-07', 'SAL-07', 'SEC-08');

test('team salary shows the team with basic salary and hides outsiders', function () {
    $leader = actingAsRole('team-leader');
    $member = User::factory()->reportsTo($leader)->create(['name' => 'Team Agent', 'basic_salary' => 61000]);
    userWithRole('agent', ['name' => 'Outside Agent']);
    slipFor($member, (int) company_today()->year, (int) company_today()->month, ['commission' => 3000]);

    $this->get(route('people.team-salary.index'))->assertOk()->assertSee('Team Agent')->assertSee('PKR 61,000')->assertSee('PKR 3,000')->assertDontSee('Outside Agent');

    actingAsRole('agent');
    $this->assertDenied($this->get(route('people.team-salary.index')));
})->group('MYS-02');
