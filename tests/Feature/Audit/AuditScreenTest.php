<?php

use App\Models\AuditLog;
use App\Models\Booking;

/*
| Audit trail UI (section 18): filters, export, archive of cleared bookings, Creator only.
*/

test('the creator sees the audit trail with filters and can export it', function () {
    $creator = actingAsRole('creator');
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.44'])->post(route('people.departments.store'), ['name' => 'Ticketing']);

    $this->get(route('admin.audit.index'))->assertOk()->assertSee('Ticketing')->assertSee('192.0.2.44');
    $this->get(route('admin.audit.index', ['ip' => '192.0.2.44']))->assertOk()->assertSee('Ticketing');
    $this->get(route('admin.audit.index', ['ip' => '10.0.0.1']))->assertOk()->assertDontSee('Ticketing');
    $this->get(route('admin.audit.index', ['event' => 'created', 'user' => $creator->id]))->assertOk()->assertSee('Ticketing');

    $csv = $this->get(route('admin.audit.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('Ticketing')->toContain('192.0.2.44');
})->group('AUD-06');

test('entries of a booking move to the archive once it is clear, and stay there', function () {
    actingAsRole('creator');
    $booking = Booking::factory()->create(['customer_name' => 'Archive Me']);

    $this->get(route('admin.audit.index', ['record' => $booking->invoice_no]))->assertSee($booking->invoice_no);
    $this->get(route('admin.audit.archive', ['record' => $booking->invoice_no]))->assertDontSee($booking->invoice_no.'</strong>', false);

    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'issued']);
    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'clear']);

    $this->get(route('admin.audit.archive', ['record' => $booking->invoice_no]))->assertOk()->assertSee('Stage changed');
    $this->get(route('admin.audit.index', ['record' => $booking->invoice_no]))->assertOk()->assertSee('No entries');
    expect(AuditLog::query()->where('booking_id', $booking->id)->count())->toBeGreaterThan(2);
})->group('AUD-07');

test('a booking keeps its own history tab', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'issued']);

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertSee('Stage changed');
})->group('AUD-06');

test('only the creator reaches the audit trail by default', function () {
    actingAsRole('team-manager');

    $this->assertDenied($this->get(route('admin.audit.index')));
    $this->assertDenied($this->get(route('admin.audit.export')));
})->group('AUD-06', 'ROL-08');

test('retired invoice numbers stay traceable', function () {
    actingAsRole('creator');
    $booking = Booking::factory()->create();
    $this->delete(route('sales.bookings.destroy', $booking->id));

    $this->get(route('admin.audit.index', ['record' => $booking->invoice_no, 'event' => 'deleted']))->assertOk()->assertSee($booking->invoice_no);
})->group('INV-04', 'AUD-01');
