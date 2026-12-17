<?php

use App\Mail\PaymentReceiptMail;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\FollowUp;

/*
| Passenger on a follow-up, new bookings month by month, and the receipt the customer gets.
*/

test('a scheduled call records the passenger name and number and shows them in the list', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['customer_name' => 'Jane Customer', 'phone' => '07000 111111']);

    // The form starts with the booking's own customer.
    $this->get(route('sales.followups.create', ['booking' => $booking->id]))->assertOk()
        ->assertSee('Passenger contact number')->assertSee('Jane Customer')->assertSee('07000 111111');

    $this->post(route('sales.followups.store'), [
        'booking_id' => $booking->id, 'type' => 'payment_call', 'assigned_to' => $agent->id, 'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
        'passenger_name' => 'Peter Passenger', 'passenger_phone' => '07999 222333',
    ])->assertSessionHasNoErrors();

    $followUp = FollowUp::query()->latest('id')->firstOrFail();
    expect($followUp->passenger_name)->toBe('Peter Passenger')->and($followUp->customerPhone())->toBe('07999 222333');

    $this->get(route('sales.followups.index'))->assertSee('Peter Passenger')->assertSee('07999 222333');
    $this->get(route('dashboard'))->assertSee('Schedule Call');
})->group('FUP-01');

test('the dashboard lists new bookings by the month they were created', function () {
    $this->travelTo('2026-12-10 12:00:00');
    $agent = actingAsRole('agent');
    Booking::factory()->ownedBy($agent)->create(['customer_name' => 'December Person', 'created_at' => '2026-12-05 10:00:00']);
    Booking::factory()->ownedBy($agent)->create(['customer_name' => 'November Person', 'created_at' => '2026-11-15 10:00:00']);
    $inMonth = fn (?string $month) => $this->get(route('dashboard', array_filter(['month' => $month])))->assertOk()->viewData('newBookings');

    expect($inMonth(null)['bookings']->pluck('customer_name')->all())->toBe(['December Person'])
        ->and($inMonth(null)['next'])->toBeNull()
        ->and($inMonth('2026-11')['bookings']->pluck('customer_name')->all())->toBe(['November Person'])
        ->and($inMonth('2026-11')['next'])->toBe('2026-12')
        ->and($inMonth('not-a-month')['month']->format('Y-m'))->toBe('2026-12');
})->group('NAV-06');

test('the receipt e-mail carries the logo and the PDF receipt', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['email' => 'payer@example.test']);
    $payment = BookingPayment::factory()->create(['booking_id' => $booking->id]);

    $mail = new PaymentReceiptMail($payment->fresh(['booking']));

    expect($mail->render())->toContain('PAYMENT RECEIPT')->toContain('<img src=')
        ->and($mail->attachments())->toHaveCount(1)
        ->and($mail->attachments()[0]->as)->toBe('receipt-'.$booking->invoice_no.'-'.$payment->id.'.pdf');
})->group('PAY-03');

test('the Creator sees the whole business this month, an agent only their own records', function () {
    $this->travelTo('2026-12-10 12:00:00');
    $agent = userWithRole('agent');
    $other = userWithRole('agent');
    Booking::factory()->ownedBy($agent)->create(['sale_price' => '1000', 'profit' => '100', 'created_at' => '2026-12-05 10:00:00']);
    Booking::factory()->ownedBy($other)->create(['sale_price' => '500', 'profit' => '50', 'created_at' => '2026-12-06 10:00:00']);

    actingAsRole('creator');
    $page = $this->get(route('dashboard'))->assertOk()->assertSee('Business this month')->assertDontSee('Bookings target');
    expect($page->viewData('business'))->toMatchArray(['bookings' => 2, 'sales' => '1500.00', 'profit' => '150.00', 'issuedBookings' => 0]);

    // The Total Sales card: every booking ever, not only this month's issued ones.
    Booking::factory()->ownedBy($other)->create(['sale_price' => '300', 'profit' => '30', 'created_at' => '2026-05-01 10:00:00']);
    $page = $this->get(route('dashboard'))->assertSee('(Overall)');
    expect($page->viewData('overall'))->toMatchArray(['count' => 3, 'sale' => '1800.00', 'profit' => '180.00']);

    $this->actingAs($agent);
    $page = $this->get(route('dashboard'))->assertOk()->assertDontSee('Business this month');
    expect($page->viewData('business'))->toBeNull()
        ->and($page->viewData('overall'))->toBeNull()
        ->and($page->viewData('newBookings')['bookings'])->toHaveCount(1);
})->group('NAV-07');

test('the invoice preview offers a copy laid out for e-mail', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['customer_name' => 'Mail Customer', 'profit' => '98765.43', 'supplier_cost_amount' => '54321.09']);

    $page = $this->get(route('sales.bookings.invoice', $booking->id))->assertOk()->assertSee('Copy for e-mail');
    preg_match('~<template id="email-copy">(.*?)</template>~s', (string) $page->getContent(), $copy);

    expect($copy[1])->toContain('Mail Customer')->toContain($booking->invoice_no)->toContain(route('brand.logo'))
        ->toContain('width="680"')
        // E-mail programs drop style sheets, and the customer never sees what the trip cost us.
        ->not->toContain('<style')->not->toContain(' class=')->not->toContain('98,765.43')->not->toContain('54,321.09');
})->group('INV-01');

test('the logo in a pasted invoice is a picture anyone can open', function () {
    $response = $this->get(route('brand.logo'))->assertOk();

    expect($response->headers->get('content-type'))->toStartWith('image/png');
})->group('INV-01');
