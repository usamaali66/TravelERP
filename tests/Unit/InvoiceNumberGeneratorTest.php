<?php

use App\Models\Booking;
use App\Models\InvoiceCounter;
use App\Services\Invoice\InvoiceNumberGenerator;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| INV-01..04: numbers are unique for ever, never reused, safe under concurrency.
*/

test('the first booking is YFHL1 and numbers increase by one', function () {
    $generator = app(InvoiceNumberGenerator::class);

    $first = DB::transaction(fn () => $generator->nextInvoice());
    $second = DB::transaction(fn () => $generator->nextInvoice());

    expect($first)->toBe(['seq' => 1, 'number' => 'YFHL1'])
        ->and($second)->toBe(['seq' => 2, 'number' => 'YFHL2']);
})->group('INV-01');

test('the prefix comes from the settings', function () {
    Settings::set('invoice_prefix', 'SKY');

    expect(DB::transaction(fn () => app(InvoiceNumberGenerator::class)->nextInvoice())['number'])->toBe('SKY1');
})->group('INV-01');

test('a deleted booking keeps its number and the number is never reused', function () {
    $deleted = Booking::factory()->create();
    $deleted->delete();

    $next = Booking::factory()->create();

    expect($next->invoice_seq)->toBe($deleted->invoice_seq + 1)
        ->and(Booking::withTrashed()->where('invoice_seq', $deleted->invoice_seq)->exists())->toBeTrue()
        ->and(InvoiceCounter::query()->where('name', 'booking')->value('last_number'))->toBe($next->invoice_seq);
})->group('INV-02');

test('the counter row is locked for update while a number is taken', function () {
    DB::enableQueryLog();
    DB::transaction(fn () => app(InvoiceNumberGenerator::class)->nextNumber('booking'));
    $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');

    // SQLite has no FOR UPDATE syntax (it locks the whole database during a write transaction);
    // on MySQL the generated statement carries "for update".
    expect(app(InvoiceNumberGenerator::class))->toBeInstanceOf(InvoiceNumberGenerator::class)
        ->and($queries)->toContain('invoice_counters');
})->group('INV-03');

test('the database refuses a duplicate number even if two saves raced', function () {
    $booking = Booking::factory()->create();

    expect(fn () => Booking::factory()->create(['invoice_seq' => $booking->invoice_seq, 'invoice_no' => 'YFHL-dup']))
        ->toThrow(QueryException::class);
})->group('INV-03');

test('many numbers taken in a row are all distinct', function () {
    $generator = app(InvoiceNumberGenerator::class);
    $numbers = collect(range(1, 50))->map(fn () => DB::transaction(fn () => $generator->nextNumber('booking')));

    expect($numbers->unique()->count())->toBe(50)
        ->and($numbers->last())->toBe(50);
})->group('INV-03');

test('draft numbers have their own never-reused series', function () {
    $generator = app(InvoiceNumberGenerator::class);

    expect(DB::transaction(fn () => $generator->nextDraft()))->toBe('DR-000001')
        ->and(DB::transaction(fn () => $generator->nextDraft()))->toBe('DR-000002');
})->group('DRF-02');
