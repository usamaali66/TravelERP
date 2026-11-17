<?php

use App\Services\Payroll\PayrollService;

/*
| SAL: the slip arithmetic.
*/

test('the worked example nets PKR 47,500', function () {
    $slip = app(PayrollService::class)->calculate([
        'basic_salary' => '52000',
        'working_days' => 26,
        'unpaid_days' => 1,
        'half_days' => 2,
        'lates' => 6,
        'lates_per_day' => 3,
        'fines' => '500',
        'security' => '2000',
        'commission' => '5000',
        'other_bonus' => '1000',
    ]);

    $amounts = collect($slip['lines'])->pluck('amount', 'code');

    expect($slip['daily_rate'])->toBe('2000.00')
        ->and($amounts['unpaid_days'])->toBe('2000.00')
        ->and($amounts['half_days'])->toBe('2000.00')
        ->and($amounts['lates'])->toBe('4000.00')
        ->and($slip['total_in'])->toBe('58000.00')
        ->and($slip['total_out'])->toBe('10500.00')
        ->and($slip['net'])->toBe('47500.00');
})->group('SAL-01', 'SAL-02');

test('lates cost whole days only: 5 lates with 3 per day cost one day', function () {
    $slip = app(PayrollService::class)->calculate(['basic_salary' => '52000', 'working_days' => 26, 'lates' => 5, 'lates_per_day' => 3]);

    expect(collect($slip['lines'])->firstWhere('code', 'lates')['amount'])->toBe('2000.00');
})->group('SAL-01');

test('the profit bonus is added only when ticked and the threshold is reached', function () {
    $service = app(PayrollService::class);
    $base = ['basic_salary' => '40000', 'working_days' => 26, 'profit_bonus_amount' => '10000'];

    expect($service->calculate([...$base, 'add_profit_bonus' => true, 'bonus_reached' => true])['total_in'])->toBe('50000.00')
        ->and($service->calculate([...$base, 'add_profit_bonus' => false, 'bonus_reached' => true])['total_in'])->toBe('40000.00')
        ->and($service->calculate([...$base, 'add_profit_bonus' => true, 'bonus_reached' => false])['total_in'])->toBe('40000.00');
})->group('SAL-03');

test('unpaid leave days and the advance repayment are deducted', function () {
    $slip = app(PayrollService::class)->calculate(['basic_salary' => '52000', 'working_days' => 26, 'unpaid_leave_days' => 3, 'advance' => '5000']);

    expect($slip['total_out'])->toBe('11000.00')->and($slip['net'])->toBe('41000.00');
})->group('SAL-06', 'LVE-05');
