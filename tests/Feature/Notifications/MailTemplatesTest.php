<?php

use App\Mail\AgentFlightReminderMail;
use App\Mail\DraftMail;
use App\Mail\FlightReminderMail;
use App\Mail\PaymentReceiptMail;
use App\Mail\PaymentRequestMail;
use App\Models\Booking;
use App\Models\DraftType;
use App\Services\Booking\DraftService;
use Database\Seeders\DraftTypeSeeder;
use Illuminate\Support\Facades\Mail;

/*
| Every e-mail the portal sends has its template and renders, and leaves from the address the client asked for.
| The array mailer keeps what would have gone to the mail server.
*/

test('every e-mail renders, including a draft of each type', function () {
    $this->seed(DraftTypeSeeder::class);
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['customer_name' => 'Mail Reader', 'email' => 'reader@example.test', 'due_date' => company_today()->addWeek()]);
    $payment = $booking->payments()->create(['amount' => '50.00', 'currency' => 'GBP', 'amount_gbp' => '50.00', 'exchange_rate' => '1', 'paid_at' => company_today(), 'method' => 'bank_transfer', 'source' => 'bank_transfer', 'received_by' => $agent->id]);

    $mails = [
        new PaymentReceiptMail($payment),
        new PaymentRequestMail($booking, 'bank_transfer', '50.00', 'Please pay', null),
        new FlightReminderMail($booking, 3),
        new AgentFlightReminderMail($booking, 3),
    ];
    foreach (DraftType::query()->get() as $type) {
        $data = collect($type->fields())->where('type', '!=', 'file')->mapWithKeys(fn (array $field) => [$field['key'] => match ($field['type']) {
            'date' => '2027-01-01', 'number' => '10', default => 'Sample',
        }])->all();
        $mails[] = new DraftMail(app(DraftService::class)->create($booking, $type, $data, null, $agent));
    }

    expect(DraftType::query()->count())->toBeGreaterThan(0);
    foreach ($mails as $mail) {
        expect($mail->render())->toContain('Mail Reader');
    }
})->group('DRF-06', 'PAY-09');

test('a recorded payment hands the receipt to the mail server at once, from the no-reply address', function () {
    config(['mail.default' => 'array', 'queue.default' => 'database']);
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['email' => 'payer@example.test', 'sale_price' => '500.00', 'remaining' => '500.00', 'received_total' => '0.00']);

    $this->post(route('sales.payments.store', $booking->id), ['amount' => '100', 'currency' => 'GBP', 'paid_at' => company_today()->toDateString(), 'method' => 'bank_transfer', 'source' => 'bank_transfer'])
        ->assertSessionHasNoErrors();

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1)
        ->and($sent[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('payer@example.test')
        ->and($sent[0]->getOriginalMessage()->getFrom()[0]->getAddress())->toBe('noreply@yourflighthub.co.uk');
    expect(session('toast')['message'])->toContain('Receipt sent.');
})->group('PAY-09');
