<?php

use App\Enums\PenaltyStatus;
use App\Models\Attendance;
use App\Models\ExchangeRate;
use App\Models\Penalty;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Services\Leave\AttendanceService;
use App\Services\Payroll\PayrollService;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/*
| Every late arrival is fined (default PKR 300); the admin can give relief on any fine, and the
| relief goes to the salary slip.
*/

function lateAgent(array $attributes = []): User
{
    return userWithRole('agent', ['shift_start' => '09:00', 'shift_end' => '18:00', 'basic_salary' => 52000, 'security_amount' => 0, ...$attributes]);
}

function signInAt(User $user, string $time, string $day = '2026-03-10'): Attendance
{
    return app(AttendanceService::class)->checkIn($user, Carbon::parse($day.' '.$time, Settings::attendanceTimezone()));
}

test('every late sign-in creates one PKR 300 fine for that day', function () {
    $agent = lateAgent();

    $late = signInAt($agent, '09:20:00');
    signInAt($agent, '11:00:00'); // a second sign-in the same day changes nothing
    $fine = Penalty::query()->where('attendance_id', $late->id)->firstOrFail();

    expect(Penalty::query()->where('user_id', $agent->id)->count())->toBe(1)
        ->and($fine->amount)->toBe('300.00')
        ->and($fine->currency)->toBe('PKR')
        ->and($fine->status)->toBe(PenaltyStatus::Active)
        ->and($fine->penalty_date->toDateString())->toBe('2026-03-10')
        ->and($fine->reason)->toContain('09:20')
        ->and($fine->rule->name)->toBe('Late arrival');

    signInAt($agent, '09:05:00', '2026-03-11');
    signInAt($agent, '08:55:00', '2026-03-12'); // on time: no fine
    expect(Penalty::query()->where('user_id', $agent->id)->count())->toBe(2);
})->group('ATT-01', 'RES-01');

test('the fine amount is a setting, and 0 switches late fines off', function () {
    $agent = lateAgent();
    Settings::set('late_fine_amount_pkr', 450);
    signInAt($agent, '09:30:00');
    expect(Penalty::query()->where('user_id', $agent->id)->value('amount'))->toBe('450.00');

    Settings::set('late_fine_amount_pkr', 0);
    signInAt($agent, '09:30:00', '2026-03-11');
    expect(Penalty::query()->where('user_id', $agent->id)->count())->toBe(1);
})->group('SET-01');

test('the Creator is never fined for being late', function () {
    $creator = creator();
    $creator->forceFill(['shift_start' => '09:00', 'shift_end' => '18:00'])->save();

    $attendance = signInAt($creator, '10:00:00');

    expect($attendance->is_late)->toBeTrue()
        ->and(Penalty::query()->where('user_id', $creator->id)->count())->toBe(0)
        ->and(Role::query()->where('slug', Role::CREATOR)->exists())->toBeTrue();
})->group('RES-01');

test('late fines are deducted on the slip instead of whole days', function () {
    $agent = lateAgent();
    foreach (['09:10:00', '09:15:00', '09:40:00', '10:05:00'] as $i => $time) {
        signInAt($agent, $time, '2026-03-0'.($i + 2));
    }

    $slip = app(PayrollService::class)->preview($agent, 2026, 3);
    $amounts = collect($slip['lines'])->pluck('amount', 'code');

    // 4 lates × PKR 300 as fines; the old "day per 3 lates" deduction is not applied on top.
    expect($amounts['fines'])->toBe('1200.00')
        ->and($amounts->has('lates'))->toBeFalse()
        ->and($slip['inputs']['lates'])->toBe(4);
})->group('SAL-01', 'RES-03');

test('relief on a fine is saved, shown as relieved when full, and added back on the slip', function () {
    $agent = lateAgent();
    signInAt($agent, '09:10:00', '2026-03-02');
    signInAt($agent, '09:10:00', '2026-03-03');
    [$first, $second] = Penalty::query()->where('user_id', $agent->id)->orderBy('id')->get()->all();
    $admin = actingAsRole('creator');

    // Partial relief keeps the fine active.
    $this->put(route('people.penalties.relief.save', $first->id), ['relief_amount' => '100', 'relief_reason' => 'Bus strike'])->assertSessionHasNoErrors();
    $first->refresh();
    expect($first->status)->toBe(PenaltyStatus::Active)
        ->and($first->relief_amount)->toBe('100.00')
        ->and($first->relief_reason)->toBe('Bus strike')
        ->and($first->relieved_by)->toBe($admin->id)
        ->and($first->relieved_at)->not->toBeNull()
        ->and($first->netAmount())->toBe('200.00');

    // Full relief saves the fine as Relieved.
    $this->put(route('people.penalties.relief.save', $second->id), ['relief_amount' => '300', 'relief_reason' => 'Approved late start'])->assertSessionHasNoErrors();
    expect($second->fresh()->status)->toBe(PenaltyStatus::Relieved)->and($second->fresh()->netAmount())->toBe('0.00');

    // The slip lists both fines and adds the relief back; relieved fines still count as fines taken.
    $slip = app(PayrollService::class)->preview($agent, 2026, 3);
    $amounts = collect($slip['lines'])->pluck('amount', 'code');
    expect($amounts['fines'])->toBe('600.00')
        ->and($amounts['fine_relief'])->toBe('400.00')
        ->and($slip['fines_total'])->toBe('600.00')
        ->and($slip['fine_relief_total'])->toBe('400.00')
        ->and($slip['penalties'])->toHaveCount(2);

    $saved = app(PayrollService::class)->save($agent, 2026, 3, [], creator());
    expect($saved->amountOf('fines'))->toBe('600.00')
        ->and($saved->amountOf('fine_relief'))->toBe('400.00')
        ->and(Penalty::query()->whereNotNull('taken_in_salary_id')->count())->toBe(2)
        ->and(Salary::query()->count())->toBe(1);

    // Once the slip is saved, relief is locked until the slip is deleted.
    $this->put(route('people.penalties.relief.save', $first->id), ['relief_amount' => '0'])->assertSessionHas('toast');
    expect($first->fresh()->relief_amount)->toBe('100.00');
})->group('RES-03', 'SAL-01');

test('the slip generate page lists the fines with relief buttons that return to the slip', function () {
    $agent = lateAgent();
    signInAt($agent, '09:10:00', '2026-03-02');
    actingAsRole('creator');
    $fine = Penalty::query()->where('user_id', $agent->id)->firstOrFail();

    $page = $this->get(route('people.salaries.create', ['user' => $agent->id, 'month' => '2026-03']))->assertOk()
        ->assertSee('Fines this month')->assertSee('Late arrival')->assertSee('Each late is fined')->assertSee('Relief');
    expect($page->getContent())->toContain('people/penalties/'.$fine->id.'/relief?')->toContain('slip-fines');

    $form = $this->get(route('people.penalties.relief', ['id' => $fine->id, 'back' => route('people.salaries.create', ['user' => $agent->id, 'month' => '2026-03'])]))
        ->assertOk()->assertSee('Fine relief')->assertSee('Reason for relief');
    expect($form->getContent())->toContain('name="back"');

    $this->put(route('people.penalties.relief.save', $fine->id), [
        'relief_amount' => '300', 'relief_reason' => 'Server outage', 'back' => route('people.salaries.create', ['user' => $agent->id, 'month' => '2026-03']),
    ])->assertRedirect(route('people.salaries.create', ['user' => $agent->id, 'month' => '2026-03']));

    // An address outside the portal is ignored.
    $this->put(route('people.penalties.relief.save', $fine->id), ['relief_amount' => '300', 'relief_reason' => 'Again', 'back' => 'https://evil.example/x'])
        ->assertRedirect(route('people.penalties.index'));
})->group('RES-03', 'SAL-01');

test('relief is validated: not more than the fine, and a reason is needed', function (array $input, string $field) {
    $agent = lateAgent();
    signInAt($agent, '09:10:00', '2026-03-02');
    actingAsRole('creator');
    $fine = Penalty::query()->where('user_id', $agent->id)->firstOrFail();

    $this->put(route('people.penalties.relief.save', $fine->id), $input)->assertSessionHasErrors($field);
    expect($fine->fresh()->relief_amount)->toBe('0.00');
})->with([
    'more than the fine' => [['relief_amount' => '301', 'relief_reason' => 'Too much'], 'relief_amount'],
    'negative' => [['relief_amount' => '-5', 'relief_reason' => 'Nope'], 'relief_amount'],
    'reason missing' => [['relief_amount' => '100', 'relief_reason' => ''], 'relief_reason'],
])->group('RES-05');

test('relief can be removed again by setting it to 0', function () {
    $agent = lateAgent();
    signInAt($agent, '09:10:00', '2026-03-02');
    actingAsRole('creator');
    $fine = Penalty::query()->where('user_id', $agent->id)->firstOrFail();

    $this->put(route('people.penalties.relief.save', $fine->id), ['relief_amount' => '300', 'relief_reason' => 'Mistake']);
    expect($fine->fresh()->status)->toBe(PenaltyStatus::Relieved);

    $this->put(route('people.penalties.relief.save', $fine->id), ['relief_amount' => '0']);
    $fresh = $fine->fresh();
    expect($fresh->status)->toBe(PenaltyStatus::Active)->and($fresh->relief_amount)->toBe('0.00')->and($fresh->relieved_by)->toBeNull();
})->group('RES-06');

test('only a role that can update restrictions may give relief, and cancelled fines cannot be relieved', function () {
    $agent = lateAgent();
    signInAt($agent, '09:10:00', '2026-03-02');
    $fine = Penalty::query()->where('user_id', $agent->id)->firstOrFail();

    $this->actingAs(userWithRole('agent'));
    $this->assertDenied($this->put(route('people.penalties.relief.save', $fine->id), ['relief_amount' => '300', 'relief_reason' => 'Self service']));
    expect($fine->fresh()->relief_amount)->toBe('0.00');

    actingAsRole('creator');
    $company = Penalty::query()->create(['applies_to' => 'company', 'amount' => 45, 'currency' => 'GBP', 'penalty_date' => '2026-03-05', 'status' => 'active']);
    $this->put(route('people.penalties.relief.save', $company->id), ['relief_amount' => '45', 'relief_reason' => 'Not salary'])->assertSessionHas('toast');
    expect($company->fresh()->relief_amount)->toBe('0.00');

    $fine->update(['status' => PenaltyStatus::Cancelled]);
    $this->put(route('people.penalties.relief.save', $fine->id), ['relief_amount' => '300', 'relief_reason' => 'Too late'])->assertSessionHas('toast');
    expect($fine->fresh()->relief_amount)->toBe('0.00');
})->group('RES-05', 'ROL-08');

test('a relieved fine in a foreign currency is converted for the slip like any other fine', function () {
    $agent = lateAgent();
    ExchangeRate::query()->create(['currency_code' => 'PKR', 'rate_to_gbp' => '0.0028', 'effective_date' => '2026-01-01', 'set_by' => creator()->id]);
    ExchangeRate::query()->create(['currency_code' => 'USD', 'rate_to_gbp' => '0.8', 'effective_date' => '2026-01-01', 'set_by' => creator()->id]);
    Penalty::query()->create(['applies_to' => 'agent', 'user_id' => $agent->id, 'amount' => 10, 'relief_amount' => 4, 'currency' => 'USD', 'penalty_date' => '2026-03-05', 'status' => 'active']);

    $amounts = collect(app(PayrollService::class)->preview($agent, 2026, 3)['lines'])->pluck('amount', 'code');

    expect($amounts['fines'])->toBe(number_format(10 * 0.8 / 0.0028, 2, '.', ''))
        ->and($amounts['fine_relief'])->toBe(number_format(4 * 0.8 / 0.0028, 2, '.', ''));
})->group('CUR-08', 'SAL-01');
