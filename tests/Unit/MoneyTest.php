<?php

use App\Support\Money;

/*
| SEC-05: money is decimal strings and bcmath, never floats.
*/

test('money adds and subtracts without float drift', function () {
    expect(Money::round(Money::add('0.1', '0.2')))->toBe('0.30')
        ->and(Money::round(Money::sub('800', '650', '0')))->toBe('150.00')
        ->and(Money::round(Money::add('19.99', '0.01', null, '')))->toBe('20.00');
})->group('SEC-05');

test('money rounds half up to two places, away from zero', function (string $value, string $expected) {
    expect(Money::round($value))->toBe($expected);
})->with([
    ['1.005', '1.01'],
    ['1.004', '1.00'],
    ['2.675', '2.68'],
    ['-1.005', '-1.01'],
    ['-0.004', '0.00'],
    ['0', '0.00'],
    ['1234.5', '1234.50'],
])->group('SEC-05');

test('money rounds only at the end', function () {
    // 3 x 33.333333 = 99.999999 -> 100.00; rounding each part first would give 99.99.
    $total = Money::add('33.333333', '33.333333', '33.333333');

    expect(Money::round($total))->toBe('100.00');
})->group('SEC-05');

test('money multiplies, divides and floors', function () {
    expect(Money::round(Money::mul('52000', '0.0027')))->toBe('140.40')
        ->and(Money::round(Money::div('52000', '26')))->toBe('2000.00')
        ->and(Money::div('10', '0'))->toBe('0')
        ->and(Money::floor(Money::div('6', '3')))->toBe('2')
        ->and(Money::floor(Money::div('5', '3')))->toBe('1')
        ->and(Money::floor('-0.5'))->toBe('-1');
})->group('SEC-05');

test('money compares and tests signs', function () {
    expect(Money::compare('10.00', '10'))->toBe(0)
        ->and(Money::compare('10.01', '10'))->toBe(1)
        ->and(Money::equals('799.999', '800'))->toBeTrue()
        ->and(Money::isZero('0.00'))->toBeTrue()
        ->and(Money::isPositive('0.01'))->toBeTrue()
        ->and(Money::isNegative('-0.01'))->toBeTrue()
        ->and(Money::min('5', '3'))->toBe('3')
        ->and(Money::max('5', '3'))->toBe('5');
})->group('SEC-05');

test('money formats with the currency code', function () {
    expect(Money::format('800', 'GBP'))->toBe('GBP 800.00')
        ->and(Money::format('1234567.891', 'GBP'))->toBe('GBP 1,234,567.89')
        ->and(Money::format('47500', 'PKR', 0))->toBe('PKR 47,500')
        ->and(Money::format('-12.5', 'USD'))->toBe('USD -12.50')
        ->and(Money::percent('150', '800'))->toBe('18.8')
        ->and(Money::percent('1', '0'))->toBe('0.0');
})->group('SEC-05');

test('money treats empty and invalid input as zero', function () {
    expect(Money::normalize(null))->toBe('0')
        ->and(Money::normalize(''))->toBe('0')
        ->and(Money::normalize('abc'))->toBe('0')
        ->and(Money::normalize('1,250.50'))->toBe('1250.50');
})->group('SEC-05');
