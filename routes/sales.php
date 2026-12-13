<?php

use App\Http\Controllers\Sales\AirlineController;
use App\Http\Controllers\Sales\BookingController;
use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\DocumentController;
use App\Http\Controllers\Sales\DraftController;
use App\Http\Controllers\Sales\DraftTypeController;
use App\Http\Controllers\Sales\FollowUpController;
use App\Http\Controllers\Sales\InquiryController;
use App\Http\Controllers\Sales\PaymentController;
use App\Http\Controllers\Sales\PerformanceController;
use App\Http\Controllers\Sales\SupplierController;
use App\Http\Controllers\Sales\TargetController;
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
Route::post('bookings/{id}/assign', [BookingController::class, 'assign'])->whereNumber('id')->name('bookings.assign');
Route::get('bookings/{id}/invoice', [BookingController::class, 'invoice'])->whereNumber('id')->name('bookings.invoice');
Route::get('bookings/{id}/invoice/pdf', [BookingController::class, 'invoicePdf'])->whereNumber('id')->name('bookings.invoice-pdf');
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

// Documents (served through the app, never by storage URL)
Route::controller(DocumentController::class)->name('documents.')->group(function (): void {
    Route::post('bookings/{booking}/documents', 'store')->whereNumber('booking')->name('store');
    Route::post('bookings/{booking}/flight-image', 'flightImage')->whereNumber('booking')->name('flight-image');
    Route::get('documents/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('documents/{id}/preview', 'preview')->whereNumber('id')->name('preview');
    Route::get('documents/{id}/edit', 'edit')->whereNumber('id')->name('edit');
    Route::put('documents/{id}', 'update')->whereNumber('id')->name('update');
    Route::get('documents/{id}/delete', 'delete')->whereNumber('id')->name('delete');
    Route::delete('documents/{id}', 'destroy')->whereNumber('id')->name('destroy');
});

// Booking drafts and draft types
Route::crud('drafts', DraftController::class, ['only' => ['index', 'create', 'store', 'show', 'edit', 'update', 'delete', 'destroy']]);
Route::post('drafts/{id}/status', [DraftController::class, 'status'])->whereNumber('id')->name('drafts.status');
Route::post('drafts/{id}/apply', [DraftController::class, 'apply'])->whereNumber('id')->name('drafts.apply');
Route::get('drafts/{id}/print', [DraftController::class, 'print'])->whereNumber('id')->name('drafts.print');
Route::post('drafts/{id}/email', [DraftController::class, 'email'])->whereNumber('id')->name('drafts.email');
Route::crud('draft-types', DraftTypeController::class);

// Inquiries (from the website or added by staff) and follow-ups
Route::crud('inquiries', InquiryController::class, ['only' => ['index', 'create', 'store', 'show', 'edit', 'update', 'delete', 'destroy']]);
Route::post('inquiries/{id}/notes', [InquiryController::class, 'notes'])->whereNumber('id')->name('inquiries.notes');
Route::crud('followups', FollowUpController::class);
Route::post('followups/{id}/complete', [FollowUpController::class, 'complete'])->whereNumber('id')->name('followups.complete');

// Performance, graphs and targets
Route::get('performance', [PerformanceController::class, 'index'])->name('performance.index');
Route::get('performance/graph', [PerformanceController::class, 'graph'])->name('performance.graph');
Route::get('performance/agents/{id}', [PerformanceController::class, 'agent'])->whereNumber('id')->name('performance.agent');
Route::get('targets', [TargetController::class, 'index'])->name('targets.index');
Route::get('targets/create', [TargetController::class, 'create'])->name('targets.create');
Route::post('targets', [TargetController::class, 'store'])->name('targets.store');
