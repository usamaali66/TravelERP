<?php

use App\Models\ExchangeRate;
use App\Services\Currency\CurrencyService;
use App\Services\Currency\RateService;
use Illuminate\Validation\ValidationException;

/*
| CUR-01..08: manual rates, latest on or before the date, ties by id, GBP = 1.
*/

function addRate(string $code, string $rate, string $date): ExchangeRate
{
    return ExchangeRate::query()->create(['currency_code' => $code, 'rate_to_gbp' => $rate, 'effective_date' => $date]);
}

test('GBP is always 1', function () {
    expect(app(RateService::class)->find('GBP', '2020-01-01'))->toBe('1')
        ->and(app(RateService::class)->find('gbp'))->toBe('1');
})->group('CUR-02');

test('the rate is the latest one on or before the date', function () {
    addRate('USD', '0.80000000', '2026-01-01');
    addRate('USD', '0.79000000', '2026-02-01');
    addRate('USD', '0.81000000', '2026-03-01');
    $rates = app(RateService::class);

    expect($rates->find('USD', '2025-12-31'))->toBeNull()
        ->and($rates->find('USD', '2026-01-15'))->toBe('0.80000000')
        ->and($rates->find('USD', '2026-02-01'))->toBe('0.79000000')
        ->and($rates->find('USD', '2026-12-31'))->toBe('0.81000000');
})->group('CUR-03');

test('a correction on the same date wins because it has the higher id', function () {
    addRate('PKR', '0.00280000', '2026-03-01');
    addRate('PKR', '0.00285000', '2026-03-01');

    expect(app(RateService::class)->find('PKR', '2026-03-10'))->toBe('0.00285000');
})->group('CUR-03');

test('a missing rate is a validation message, never an exception page', function () {
    expect(fn () => app(RateService::class)->rate('USD', '2026-03-01'))
        ->toThrow(ValidationException::class, 'No exchange rate for USD. Add one in Exchange rates.');
})->group('CUR-04');

test('rates are never edited', function () {
    $rate = addRate('USD', '0.80000000', '2026-01-01');

    expect(fn () => $rate->update(['rate_to_gbp' => '0.9']))->toThrow(LogicException::class);
})->group('CUR-03');

test('convert goes through GBP', function () {
    addRate('USD', '0.80000000', '2026-01-01');
    addRate('PKR', '0.00280000', '2026-01-01');
    $currency = app(CurrencyService::class);

    expect($currency->convert('100', 'USD', 'GBP', '2026-02-01'))->toBe('80.00')
        ->and($currency->convert('80', 'GBP', 'USD', '2026-02-01'))->toBe('100.00')
        ->and($currency->convert('100000', 'PKR', 'GBP', '2026-02-01'))->toBe('280.00')
        ->and($currency->convert('100', 'USD', 'PKR', '2026-02-01'))->toBe('28571.43')
        ->and($currency->convert('5', 'GBP', 'GBP'))->toBe('5.00')
        ->and($currency->convert('5', 'EUR', 'GBP'))->toBeNull()
        ->and($currency->toGbp('650', '1'))->toBe('650.00');
})->group('CUR-08');
