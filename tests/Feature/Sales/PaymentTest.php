<?php

use App\Mail\PaymentReceiptMail;
use App\Mail\PaymentRequestMail;
use App\Models\Booking;
use App\Models\ExchangeRate;
use App\Support\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

/*
| Payments (9.5): sources, receipts, requests, recalculation. No payment API exists.
*/

beforeEach(fn () => Mail::fake());

function paymentInput(array $overrides = []): array
{
    return [
        'amount' => '150',
        'currency' => 'GBP',
        'paid_at' => company_today()->toDateString(),
        'method' => 'payment_link',
        'source' => 'teya',
        'reference' => 'TEYA-998',
        ...$overrides,
    ];
}

test('recording a payment recalculates the booking and queues a receipt', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['sale_price' => '400.00', 'remaining' => '400.00']);

    $this->post(route('sales.payments.store', $booking->id), paymentInput())
        ->assertRedirect(route('sales.bookings.show', $booking->id).'#tab-payments');

    $booking->refresh();
    expect($booking->received_total)->toBe('150.00')
        ->and($booking->remaining)->toBe('250.00')
        ->and($booking->payments()->first()->source)->toBe('teya')
        ->and($booking->payments()->first()->received_by)->toBe($agent->id);

    Mail::assertQueued(PaymentReceiptMail::class);
})->group('PAY-03', 'PAY-06');

test('a payment in another currency is stored with its rate and GBP value', function () {
    $agent = actingAsRole('agent');
    ExchangeRate::query()->create(['currency_code' => 'USD', 'rate_to_gbp' => '0.80', 'effective_date' => company_today()->subWeek()->toDateString()]);
    $booking = Booking::factory()->ownedBy($agent)->create();

    $this->post(route('sales.payments.store', $booking->id), paymentInput(['amount' => '100', 'currency' => 'USD']))->assertSessionHasNoErrors();

    $payment = $booking->payments()->firstOrFail();
    expect($payment->amount_gbp)->toBe('80.00')
        ->and((string) $payment->exchange_rate)->toBe('0.80000000')
        ->and($booking->fresh()->received_total)->toBe('80.00');
})->group('CUR-06');

test('editing and removing payments recalculates remaining', function () {
    $creator = actingAsRole('creator');
    $booking = Booking::factory()->create();
    $this->post(route('sales.payments.store', $booking->id), paymentInput(['amount' => '100']));
    $payment = $booking->payments()->firstOrFail();

    $this->put(route('sales.payments.update', $payment->id), paymentInput(['amount' => '250']))->assertSessionHasNoErrors();
    expect($booking->fresh()->remaining)->toBe('150.00');

    $this->get(route('sales.payments.delete', $payment->id))->assertOk();
    $this->delete(route('sales.payments.destroy', $payment->id))->assertRedirect();
    expect($booking->fresh()->received_total)->toBe('0.00')->and($booking->fresh()->remaining)->toBe('400.00');
})->group('PAY-04');

test('payment input is validated', function (array $overrides, string $field) {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $this->post(route('sales.payments.store', $booking->id), paymentInput($overrides))->assertSessionHasErrors($field);
})->with([
    'zero amount' => [['amount' => '0'], 'amount'],
    'unknown source' => [['source' => 'stripe'], 'source'],
    'missing source' => [['source' => ''], 'source'],
    'future date' => [['paid_at' => now()->addMonth()->toDateString()], 'paid_at'],
    'currency without a rate' => [['currency' => 'USD'], 'currency'],
])->group('PAY-06');

test('a payment request is a plain e-mail with the pasted link or bank details', function () {
    $agent = actingAsRole('agent');
    Settings::set('bank_details_text', "Sky Bank\nSort code 00-00-00\nAccount 12345678");
    $booking = Booking::factory()->ownedBy($agent)->create(['email' => 'payer@example.test']);

    $this->post(route('sales.payments.request-send', $booking->id), ['method' => 'payment_link', 'amount' => '200', 'link' => 'https://pay.example.test/abc'])
        ->assertRedirect();
    $this->post(route('sales.payments.request-send', $booking->id), ['method' => 'bank_transfer', 'amount' => '200'])->assertRedirect();

    Mail::assertQueued(PaymentRequestMail::class, 2);
    Mail::assertQueued(PaymentRequestMail::class, function (PaymentRequestMail $mail) {
        return $mail->method === 'bank_transfer' && str_contains($mail->render(), 'Sort code 00-00-00') && $mail->hasTo('payer@example.test');
    });
    Mail::assertQueued(PaymentRequestMail::class, fn (PaymentRequestMail $mail) => str_contains($mail->render(), 'https://pay.example.test/abc'));
})->group('PAY-02');

test('a receipt can be resent and downloaded as PDF', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $this->post(route('sales.payments.store', $booking->id), paymentInput());
    $payment = $booking->payments()->firstOrFail();

    $this->post(route('sales.payments.resend', $payment->id))->assertRedirect();
    Mail::assertQueued(PaymentReceiptMail::class, 2);

    $this->get(route('sales.payments.receipt', $payment->id))->assertOk()->assertHeader('content-type', 'application/pdf');
})->group('PAY-03');

test('read-only staff can see payments but not add them', function () {
    $user = actingAsRole('read-only');
    $booking = Booking::factory()->ownedBy($user)->create();

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertDontSee('Add payment');
    $this->assertDenied($this->post(route('sales.payments.store', $booking->id), paymentInput()));
    expect($booking->payments()->count())->toBe(0);
})->group('ROL-08');

test('there is no payment provider client anywhere in the application', function () {
    $code = collect(File::allFiles(app_path()))->map(fn ($file) => strtolower($file->getContents()))->implode("\n");

    expect($code)->not->toContain('api.teya')
        ->and($code)->not->toContain('api.paypal')
        ->and($code)->not->toContain('paypal-sdk');
})->group('PAY-06');
