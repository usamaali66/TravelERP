<?php

use App\Mail\PaymentReceiptMail;
use App\Mail\PaymentRequestMail;
use App\Models\Booking;
use App\Models\Document;
use App\Models\ExchangeRate;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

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

test('a payment takes a receipt file as PDF, any image or Word, shown on the payment row', function (string $name, string $mime) {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['sale_price' => '400.00', 'remaining' => '400.00']);

    $this->post(route('sales.payments.store', $booking->id), paymentInput(['receipt_file' => UploadedFile::fake()->create($name, 40, $mime)]))
        ->assertSessionHasNoErrors()->assertRedirect(route('sales.bookings.show', $booking->id).'#tab-payments');

    $payment = $booking->payments()->firstOrFail();
    $document = $payment->documents()->firstOrFail();
    expect($document->category)->toBe('payment_receipt')
        ->and($document->original_name)->toBe($name)
        ->and($document->path)->toStartWith('yourflights/bookings/'.$booking->invoice_no.'/payments/payment_receipt/');
    Storage::disk('local')->assertExists($document->path);

    $route = str_starts_with($mime, 'image/') || $mime === 'application/pdf' ? 'sales.documents.preview' : 'sales.documents.show';
    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertSee(route($route, $document->id), false)->assertSee('>Receipt</a>', false);
    $this->get(route($route, $document->id))->assertOk();
})->with([
    'pdf' => ['bank-slip.pdf', 'application/pdf'],
    'png' => ['screenshot.png', 'image/png'],
    'webp' => ['teya.webp', 'image/webp'],
    'jpg' => ['photo.jpg', 'image/jpeg'],
    'heic' => ['iphone.heic', 'image/heic'],
    'docx' => ['receipt.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'doc' => ['receipt.doc', 'application/msword'],
])->group('PAY-08');

test('a receipt file that is not a PDF, image or Word file is refused', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['sale_price' => '400.00', 'remaining' => '400.00']);

    $this->post(route('sales.payments.store', $booking->id), paymentInput(['receipt_file' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload')]))
        ->assertSessionHasErrors('receipt_file');
    $this->post(route('sales.payments.store', $booking->id), paymentInput(['receipt_file' => UploadedFile::fake()->create('notes.docx', 10, 'text/html')]))
        ->assertSessionHasErrors('receipt_file');

    expect($booking->payments()->count())->toBe(0)->and(Document::query()->count())->toBe(0);
})->group('PAY-08', 'DOC-07');

test('editing a payment with a new receipt replaces the file; deleting the payment removes its receipt', function () {
    actingAsRole('creator');
    $booking = Booking::factory()->create(['sale_price' => '400.00', 'remaining' => '400.00']);
    $this->post(route('sales.payments.store', $booking->id), paymentInput(['receipt_file' => UploadedFile::fake()->image('first.png')]));
    $payment = $booking->payments()->firstOrFail();
    $oldPath = $payment->documents()->firstOrFail()->path;

    $this->get(route('sales.payments.edit', $payment->id))->assertOk()->assertSee('Current: first.png');
    $this->put(route('sales.payments.update', $payment->id), paymentInput(['receipt_file' => UploadedFile::fake()->create('second.pdf', 20, 'application/pdf')]))->assertSessionHasNoErrors();

    expect($payment->documents()->count())->toBe(1)->and($payment->documents()->first()->original_name)->toBe('second.pdf');
    Storage::disk('local')->assertMissing($oldPath);

    $this->delete(route('sales.payments.destroy', $payment->id))->assertRedirect();
    expect(Document::query()->count())->toBe(0)->and(Document::onlyTrashed()->count())->toBe(1);
})->group('PAY-08');

test('the documents panel takes Word and any image for payment receipts only', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $word = fn () => UploadedFile::fake()->create('receipt.docx', 20, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

    $this->post(route('sales.documents.store', $booking->id), ['category' => 'passport', 'files' => [$word()]])->assertSessionHasErrors('files.0');
    $this->post(route('sales.documents.store', $booking->id), ['category' => 'payment_receipt', 'files' => [$word(), UploadedFile::fake()->create('slip.heic', 20, 'image/heic')]])->assertSessionHasNoErrors();

    expect($booking->documents()->where('category', 'payment_receipt')->count())->toBe(2);
})->group('PAY-08');
