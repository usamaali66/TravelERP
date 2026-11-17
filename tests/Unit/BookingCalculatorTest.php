<?php

use App\Services\Booking\BookingCalculator;

/*
| BKG-14: sale price, profit and remaining are computed in one place.
*/

test('the worked example gives sale 800, profit 150 and remaining 500', function () {
    $figures = app(BookingCalculator::class)->calculate(
        [['fare' => '400'], ['fare' => '400']],
        supplierCostAmount: '650',
        exchangeRate: '1',
        received: '300',
    );

    expect($figures['sale_price'])->toBe('800.00')
        ->and($figures['supplier_cost_gbp'])->toBe('650.00')
        ->and($figures['profit'])->toBe('150.00')
        ->and($figures['remaining'])->toBe('500.00');
})->group('BKG-14');

test('admin fees, taxes and card charges are part of the formula', function () {
    $figures = app(BookingCalculator::class)->calculate([
        ['fare' => '400', 'admin_fees' => '25', 'additional_taxes' => '12.50', 'card_charges_deduction' => '8.20'],
        ['fare' => '350', 'admin_fees' => '25', 'additional_taxes' => '0', 'card_charges_deduction' => '7.30'],
    ], '600', '1', '0');

    expect($figures['passenger_totals'])->toBe(['437.50', '375.00'])
        ->and($figures['sale_price'])->toBe('812.50')
        ->and($figures['card_charges_total'])->toBe('15.50')
        ->and($figures['profit'])->toBe('197.00')
        ->and($figures['remaining'])->toBe('812.50');
})->group('BKG-14');

test('a supplier cost in another currency is converted with the booking rate', function () {
    $figures = app(BookingCalculator::class)->calculate([['fare' => '500']], '150000', '0.0028', '0');

    expect($figures['supplier_cost_gbp'])->toBe('420.00')
        ->and($figures['profit'])->toBe('80.00');
})->group('BKG-14', 'CUR-05');

test('rounding happens once, at the end, half up', function () {
    // 3 × 0.005 GBP card charges = 0.015 → 0.02 (rounding each would give 0.03).
    $figures = app(BookingCalculator::class)->calculate([
        ['fare' => '100', 'card_charges_deduction' => '0.005'],
        ['fare' => '100', 'card_charges_deduction' => '0.005'],
        ['fare' => '100', 'card_charges_deduction' => '0.005'],
    ], '100.333', '1', '0');

    expect($figures['card_charges_total'])->toBe('0.02')
        ->and($figures['supplier_cost_gbp'])->toBe('100.33')
        // 300 − 100.333 − 0.015 = 199.652 → 199.65
        ->and($figures['profit'])->toBe('199.65');
})->group('BKG-14');

test('a loss shows as a negative profit', function () {
    expect(app(BookingCalculator::class)->calculate([['fare' => '100']], '150')['profit'])->toBe('-50.00');
})->group('BKG-14');
