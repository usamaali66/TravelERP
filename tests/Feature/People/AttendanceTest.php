<?php

use App\Models\Attendance;
use App\Services\Leave\AttendanceService;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/*
| Attendance time zone (separate from the company clock) and overnight shifts.
*/

test('attendance is recorded in the attendance time zone while the company clock runs on UK time', function () {
    Settings::set('timezone', 'Europe/London');
    Settings::set('attendance_timezone', 'Asia/Karachi');
    $user = userWithRole('agent', ['shift_start' => '13:00', 'shift_end' => '22:00']);

    // 08:20 in London (GMT) is 13:20 in Karachi: 20 minutes after the 13:00 shift start.
    $attendance = app(AttendanceService::class)->checkIn($user, Carbon::parse('2026-01-12 08:20:00', 'Europe/London'));

    expect($attendance->date->toDateString())->toBe('2026-01-12')
        ->and($attendance->check_in)->toBe('13:20:00')
        ->and($attendance->is_late)->toBeTrue()
        ->and(company_tz())->toBe('Europe/London');
})->group('ATT-01', 'SET-01');

test('an overnight shift keeps after-midnight sign-outs on the day the shift started', function () {
    Settings::set('attendance_timezone', 'Asia/Karachi');
    $user = userWithRole('agent', ['shift_start' => '18:15', 'shift_end' => '03:00']);
    $service = app(AttendanceService::class);

    $attendance = $service->checkIn($user, Carbon::parse('2026-01-12 18:10:00', 'Asia/Karachi'));
    expect($attendance->is_late)->toBeFalse();

    $service->checkOut($user, Carbon::parse('2026-01-13 02:30:00', 'Asia/Karachi'));

    $attendance->refresh();
    expect(Attendance::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and($attendance->date->toDateString())->toBe('2026-01-12')
        ->and($attendance->check_out)->toBe('02:30:00')
        ->and($attendance->left_early)->toBeTrue();
})->group('ATT-02');

test('an overnight shift signed out after its end is not leaving early', function () {
    Settings::set('attendance_timezone', 'Asia/Karachi');
    $user = userWithRole('agent', ['shift_start' => '18:15', 'shift_end' => '03:00']);
    $service = app(AttendanceService::class);

    $service->checkIn($user, Carbon::parse('2026-01-12 18:20:00', 'Asia/Karachi'));
    $attendance = $service->checkOut($user, Carbon::parse('2026-01-13 03:10:00', 'Asia/Karachi'));

    expect($attendance)->not->toBeNull()
        ->and($attendance->date->toDateString())->toBe('2026-01-12')
        ->and($attendance->is_late)->toBeTrue()
        ->and($attendance->left_early)->toBeFalse();
})->group('ATT-02');

test('a first sign-in after midnight belongs to the overnight shift that started the day before', function () {
    Settings::set('attendance_timezone', 'Asia/Karachi');
    $user = userWithRole('agent', ['shift_start' => '18:15', 'shift_end' => '03:00']);

    $attendance = app(AttendanceService::class)->checkIn($user, Carbon::parse('2026-01-13 00:40:00', 'Asia/Karachi'));

    expect($attendance->date->toDateString())->toBe('2026-01-12')
        ->and($attendance->is_late)->toBeTrue();
})->group('ATT-01');
