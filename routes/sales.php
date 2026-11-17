<?php

use App\Http\Controllers\Sales\AirlineController;
use App\Http\Controllers\Sales\BookingController;
use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\PaymentController;
use App\Http\Controllers\Sales\SupplierController;
use Illuminate\Support\Facades\Route;

/*
| A. Flight sales. Loaded inside the guarded group (web + auth + app) with the
| "sales." name prefix. Every route name must resolve in config/permissions.php.
*/

$standard = ['index', 'export', 'create', 'store', 'edit', 'update', 'delete', 'destroy'];

Route::crud('suppliers', SupplierController::class, ['only' => $standard]);
Route::crud('airlines', AirlineController::class, ['only' => $standard]);

Route::get('customers/suggest', [CustomerController::class, 'suggest'])->name('customers.suggest');
Route::crud('customers', CustomerController::class, ['only' => [...$standard, 'show']]);

// Bookings
Route::get('bookings/badge', [BookingController::class, 'badge'])->name('bookings.badge');
Route::crud('bookings', BookingController::class, ['only' => [...$standard, 'show']]);
Route::post('bookings/{id}/duplicate', [BookingController::class, 'duplicate'])->whereNumber('id')->name('bookings.duplicate');
Route::post('bookings/{id}/stage', [BookingController::class, 'stage'])->whereNumber('id')->name('bookings.stage');
Route::post('bookings/{id}/notes', [BookingController::class, 'notes'])->whereNumber('id')->name('bookings.notes');

// Payments (allowed in any stage)
Route::controller(PaymentController::class)->name('payments.')->group(function (): void {
    Route::get('bookings/{booking}/payments/create', 'create')->whereNumber('booking')->name('create');
    Route::post('bookings/{booking}/payments', 'store')->whereNumber('booking')->name('store');
    Route::get('bookings/{booking}/payment-request', 'request')->whereNumber('booking')->name('request');
    Route::post('bookings/{booking}/payment-request', 'requestSend')->whereNumber('booking')->name('request-send');
    Route::get('payments/{id}/edit', 'edit')->whereNumber('id')->name('edit');
    Route::put('payments/{id}', 'update')->whereNumber('id')->name('update');
    Route::get('payments/{id}/delete', 'delete')->whereNumber('id')->name('delete');
    Route::delete('payments/{id}', 'destroy')->whereNumber('id')->name('destroy');
    Route::post('payments/{id}/resend', 'resend')->whereNumber('id')->name('resend');
    Route::get('payments/{id}/receipt', 'receipt')->whereNumber('id')->name('receipt');
});
