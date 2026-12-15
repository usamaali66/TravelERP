<?php

use App\Enums\BookingStage;
use App\Enums\InquiryStatus;
use App\Mail\PaymentReceiptMail;
use App\Models\Airline;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Inquiry;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
| Phase 3: the booking form, stages, locking, duplicate file, delete, lists and scope.
*/

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->supplier = Supplier::query()->create(['name' => 'Sky Consolidators', 'billing_currency' => 'GBP']);
    $this->airline = Airline::query()->create(['code' => 'PK', 'name' => 'Pakistan International']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function bookingInput(array $overrides = []): array
{
    return [
        'supplier_id' => test()->supplier->id,
        'title' => 'mr',
        'customer_name' => 'Imran Ali',
        'phone' => '+44 7700 900123',
        'email' => 'imran@example.test',
        'post_code' => 'E1 6AN',
        'airline_id' => test()->airline->id,
        'departure_airport' => 'LHR',
        'destination' => 'ISB',
        'departure_date' => company_today()->addDays(30)->toDateString(),
        'flight_type' => 'one_way',
        'pnr' => 'ABC123',
        'booking_class' => 'economy',
        'stopover_type' => 'direct',
        'passengers_count' => 2,
        'passengers' => [
            ['title' => 'mr', 'first_name' => 'Imran', 'surname' => 'Ali', 'date_of_birth' => '1985-04-02', 'fare' => '400'],
            ['title' => 'mrs', 'first_name' => 'Sana', 'surname' => 'Ali', 'date_of_birth' => '1988-09-12', 'fare' => '400'],
        ],
        'supplier_cost_amount' => '650',
        'supplier_cost_currency' => 'GBP',
        'flight_details' => '<p>Check-in opens <b>3 hours</b> before.</p>',
        'airline_segments' => "PK 786 LHR-ISB 10:30\nBaggage 2x23kg",
        'payment_method' => 'card_charge',
        'payment_source' => 'paypal',
        'payment_type' => 'partial',
        'received_now' => '300',
        'due_date' => company_today()->addDays(7)->toDateString(),
        ...$overrides,
    ];
}

test('the worked example saves sale 800, profit 150 and remaining 500 with the first payment', function () {
    $agent = actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('sales.bookings.index', ['list' => 'new']))
        ->assertSessionHas('toast.message', 'New Booking Added!');

    $booking = Booking::query()->with('passengers', 'payments')->firstOrFail();

    expect($booking->invoice_no)->toBe('YFHL1')
        ->and($booking->sale_price)->toBe('800.00')
        ->and($booking->supplier_cost_gbp)->toBe('650.00')
        ->and($booking->profit)->toBe('150.00')
        ->and($booking->received_total)->toBe('300.00')
        ->and($booking->remaining)->toBe('500.00')
        ->and($booking->stage)->toBe(BookingStage::Booking)
        ->and($booking->created_by)->toBe($agent->id)
        ->and($booking->passengers)->toHaveCount(2)
        ->and($booking->payments)->toHaveCount(1)
        ->and($booking->payments->first()->source)->toBe('paypal')
        ->and($booking->airline_segments)->toBe("PK 786 LHR-ISB 10:30\nBaggage 2x23kg");

    Mail::assertSent(PaymentReceiptMail::class, fn ($mail) => $mail->hasTo('imran@example.test') && $mail->hasFrom('noreply@yourflighthub.co.uk'));
})->group('BKG-10', 'BKG-14', 'PAY-03', 'SEG-01');

test('figures sent by the browser are ignored and recomputed', function () {
    actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput(['sale_price' => '1', 'profit' => '99999', 'remaining' => '0']))->assertSessionHasNoErrors();

    expect(Booking::query()->firstOrFail()->profit)->toBe('150.00');
})->group('BKG-14');

test('the booking form has every part with Flight Details then Airline Segments', function () {
    actingAsRole('agent');

    $html = $this->get(route('sales.bookings.create'))->assertOk()->getContent();

    expect(strpos($html, '>Flight Details<'))->toBeLessThan(strpos($html, '>Airline Segments<'))
        ->and($html)->toContain('name="airline_segments"')
        ->and(substr_count($html, '<textarea id="f-airline_segments"'))->toBe(1)
        ->and($html)->toContain('name="passengers[0][card_charges_deduction]"')
        ->and($html)->toContain('name="payment_source"');
})->group('BKG-12', 'BKG-13');

test('the booking form validates its required rules on the server', function (array $overrides, string $field) {
    actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput($overrides))->assertSessionHasErrors($field);
    expect(Booking::query()->count())->toBe(0);
})->with([
    'supplier' => [['supplier_id' => null], 'supplier_id'],
    'customer name' => [['customer_name' => ''], 'customer_name'],
    'e-mail' => [['email' => 'not-an-email'], 'email'],
    'PNR' => [['pnr' => ''], 'pnr'],
    'return date for a round trip' => [['flight_type' => 'round'], 'return_date'],
    'return before departure' => [['flight_type' => 'round', 'return_date' => company_today()->toDateString()], 'return_date'],
    'stop details' => [['stopover_type' => 'with_stop'], 'stopover_detail'],
    'unknown class' => [['booking_class' => 'rocket'], 'booking_class'],
    'passenger count mismatch' => [['passengers_count' => 3], 'passengers_count'],
    'passenger surname' => [['passengers' => [['title' => 'mr', 'first_name' => 'A', 'surname' => '', 'date_of_birth' => '1990-01-01', 'fare' => '100']], 'passengers_count' => 1], 'passengers.0.surname'],
    'future date of birth' => [['passengers' => [['title' => 'mr', 'first_name' => 'A', 'surname' => 'B', 'date_of_birth' => now()->addYear()->toDateString(), 'fare' => '100']], 'passengers_count' => 1], 'passengers.0.date_of_birth'],
    'negative fare' => [['passengers' => [['title' => 'mr', 'first_name' => 'A', 'surname' => 'B', 'date_of_birth' => '1990-01-01', 'fare' => '-5']], 'passengers_count' => 1], 'passengers.0.fare'],
    'partial without due date' => [['due_date' => null], 'due_date'],
    'due date in the past' => [['due_date' => company_today()->subDay()->toDateString()], 'due_date'],
    'payment source' => [['payment_source' => null], 'payment_source'],
])->group('BKG-10', 'BKG-15', 'PAY-04');

test('a one-way trip needs no return date', function () {
    actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput(['flight_type' => 'one_way', 'return_date' => null]))->assertSessionHasNoErrors();
})->group('BKG-15');

test('a full payment must equal the sale price', function () {
    actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput(['payment_type' => 'full', 'received_now' => '500', 'due_date' => null]))
        ->assertSessionHasErrors('received_now');

    $this->post(route('sales.bookings.store'), bookingInput(['payment_type' => 'full', 'received_now' => '800', 'due_date' => null]))
        ->assertSessionHasNoErrors();

    $booking = Booking::query()->firstOrFail();
    expect($booking->remaining)->toBe('0.00')
        ->and($booking->due_date)->toBeNull()
        // A full payment never skips a stage.
        ->and($booking->stage)->toBe(BookingStage::Booking);
})->group('PAY-04', 'BKG-02');

test('a supplier cost in PKR uses the rate in force and keeps it', function () {
    actingAsRole('agent');
    ExchangeRate::query()->create(['currency_code' => 'PKR', 'rate_to_gbp' => '0.0028', 'effective_date' => company_today()->subMonth()->toDateString()]);

    $this->post(route('sales.bookings.store'), bookingInput(['supplier_cost_amount' => '200000', 'supplier_cost_currency' => 'PKR']))->assertSessionHasNoErrors();
    $booking = Booking::query()->firstOrFail();

    expect($booking->supplier_cost_gbp)->toBe('560.00')
        ->and($booking->profit)->toBe('240.00')
        ->and((string) $booking->exchange_rate_used)->toBe('0.00280000');

    // A later rate never changes the saved booking.
    ExchangeRate::query()->create(['currency_code' => 'PKR', 'rate_to_gbp' => '0.0030', 'effective_date' => company_today()->toDateString()]);
    expect($booking->fresh()->supplier_cost_gbp)->toBe('560.00');
})->group('CUR-05', 'CUR-06');

test('a missing exchange rate is a form error, not an error page', function () {
    actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput(['supplier_cost_currency' => 'USD']))
        ->assertSessionHasErrors(['supplier_cost_currency' => 'No exchange rate for USD. Add one in Exchange rates.']);
})->group('CUR-04');

test('only the creator can override the exchange rate, with a reason', function () {
    ExchangeRate::query()->create(['currency_code' => 'USD', 'rate_to_gbp' => '0.80', 'effective_date' => company_today()->subMonth()->toDateString()]);

    actingAsRole('agent');
    $this->post(route('sales.bookings.store'), bookingInput(['supplier_cost_amount' => '500', 'supplier_cost_currency' => 'USD', 'exchange_rate_override' => '0.5', 'exchange_rate_override_reason' => 'x']))->assertSessionHasNoErrors();
    expect((string) Booking::query()->latest('id')->first()->exchange_rate_used)->toBe('0.80000000');

    actingAsRole('creator');
    $this->post(route('sales.bookings.store'), bookingInput(['supplier_cost_amount' => '500', 'supplier_cost_currency' => 'USD', 'exchange_rate_override' => '0.75']))
        ->assertSessionHasErrors('exchange_rate_override_reason');
    $this->post(route('sales.bookings.store'), bookingInput(['supplier_cost_amount' => '500', 'supplier_cost_currency' => 'USD', 'exchange_rate_override' => '0.75', 'exchange_rate_override_reason' => 'Supplier invoice rate']))
        ->assertSessionHasNoErrors();

    $booking = Booking::query()->latest('id')->firstOrFail();
    expect($booking->exchange_rate_overridden)->toBeTrue()
        ->and($booking->supplier_cost_gbp)->toBe('375.00');

    $entry = AuditLog::query()->where('event', 'rate_overridden')->where('auditable_id', $booking->id)->firstOrFail();
    expect($entry->new_values['reason'])->toBe('Supplier invoice rate');
})->group('CUR-07', 'AUD-03');

test('flight details are sanitized before they are stored', function () {
    actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput([
        'flight_details' => '<p onclick="steal()">Hi<script>alert(1)</script></p><img src="javascript:alert(1)"><a href="https://ok.example">ok</a>',
    ]))->assertSessionHasNoErrors();

    $html = (string) Booking::query()->firstOrFail()->flight_details;
    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('onclick')
        ->and($html)->not->toContain('javascript:')
        ->and($html)->toContain('https://ok.example');
})->group('SEC-11');

test('passport pictures are saved as booking documents with the booking', function () {
    actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput([
        'passports' => [UploadedFile::fake()->image('passport.jpg')],
    ]))->assertSessionHasNoErrors();

    $booking = Booking::query()->firstOrFail();
    expect($booking->documents()->where('category', 'passport')->count())->toBe(1);
})->group('BKG-10', 'DOC-01');

test('a returning customer is reused by phone and two namesakes stay separate', function () {
    actingAsRole('agent');

    $this->post(route('sales.bookings.store'), bookingInput())->assertSessionHasNoErrors();
    $this->post(route('sales.bookings.store'), bookingInput(['customer_name' => 'Imran A.', 'email' => 'other@example.test', 'pnr' => 'XYZ987']))->assertSessionHasNoErrors();
    $this->post(route('sales.bookings.store'), bookingInput(['phone' => '+44 7700 900555', 'email' => 'namesake@example.test']))->assertSessionHasNoErrors();

    $bookings = Booking::query()->orderBy('id')->get();
    expect($bookings[1]->customer_id)->toBe($bookings[0]->customer_id)
        ->and($bookings[2]->customer_id)->not->toBe($bookings[0]->customer_id)
        ->and(Customer::query()->count())->toBe(2)
        // Each booking keeps its own snapshot of the customer.
        ->and($bookings[1]->customer_name)->toBe('Imran A.')
        ->and($bookings[0]->customer_name)->toBe('Imran Ali');
})->group('CUS-01', 'CUS-03');

test('converting an inquiry links it and marks it converted', function () {
    $agent = actingAsRole('agent');
    $inquiry = Inquiry::query()->create(['name' => 'Web Lead', 'email' => 'lead@example.test', 'status' => InquiryStatus::Intake, 'assigned_to' => $agent->id]);

    $this->post(route('sales.bookings.store'), bookingInput(['inquiry_id' => $inquiry->id]))->assertSessionHasNoErrors();

    $booking = Booking::query()->firstOrFail();
    expect($inquiry->fresh()->status)->toBe(InquiryStatus::Converted)
        ->and($inquiry->fresh()->converted_booking_id)->toBe($booking->id);
})->group('FUP-01');

test('an agent cannot convert an inquiry assigned to someone else', function () {
    actingAsRole('agent');
    $inquiry = Inquiry::query()->create(['name' => 'Not mine', 'status' => InquiryStatus::Intake, 'assigned_to' => userWithRole('agent')->id]);

    $this->assertDenied($this->post(route('sales.bookings.store'), bookingInput(['inquiry_id' => $inquiry->id])));
    expect(Booking::query()->count())->toBe(0);
})->group('SEC-08');

test('stages move booking → issued → clear and back, and nothing else', function () {
    $leader = actingAsRole('team-leader');
    $booking = Booking::factory()->ownedBy(userWithRole('agent', ['reports_to_id' => $leader->id]))->create();

    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'clear'])->assertSessionHasErrors(['stage' => 'Invalid booking stage transition']);
    expect($booking->fresh()->stage)->toBe(BookingStage::Booking);

    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'issued'])->assertSessionHasNoErrors();
    expect($booking->fresh()->stage)->toBe(BookingStage::Issued)->and($booking->fresh()->issued_at)->not->toBeNull();

    $issuedOn = $booking->fresh()->issued_at;
    $this->travel(10)->minutes();
    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'clear'])->assertSessionHasNoErrors();
    expect($booking->fresh()->stage)->toBe(BookingStage::Clear)->and($booking->fresh()->cleared_at)->not->toBeNull()
        ->and($booking->fresh()->issued_at->equalTo($issuedOn))->toBeTrue();

    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'issued'])->assertSessionHasNoErrors();
    expect($booking->fresh()->issued_at->equalTo($issuedOn))->toBeTrue();
    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'clear'])->assertSessionHasNoErrors();

    $this->post(route('sales.bookings.stage', $booking->id), ['stage' => 'booking'])->assertSessionHasNoErrors();
    expect($booking->fresh()->stage)->toBe(BookingStage::Booking)->and($booking->fresh()->cleared_at)->toBeNull()
        ->and($booking->fresh()->issued_at)->toBeNull();

    expect($booking->stageLogs()->count())->toBe(5)
        ->and(AuditLog::query()->where('event', 'stage_changed')->where('booking_id', $booking->id)->count())->toBe(5);
})->group('BKG-01');

test('an agent can issue a booking and then cannot move it any further or back', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $url = route('sales.bookings.stage', $booking->id);

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertSee('Move to Issued');
    $this->post($url, ['stage' => 'issued'])->assertSessionHasNoErrors();

    foreach (['clear', 'booking'] as $stage) {
        $this->post($url, ['stage' => $stage])->assertRedirect(route('dashboard'));
    }
    expect($booking->fresh()->stage)->toBe(BookingStage::Issued)->and($booking->stageLogs()->count())->toBe(1);

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()
        ->assertDontSee($url, false)->assertSee('Only your manager or the Admin can move it now');
    $this->assertDenied($this->get(route('sales.bookings.edit', $booking->id)));
})->group('BKG-19', 'SEC-08');

test('the Admin moves any agent\'s booking to the next stage or back, and each move is in its history', function () {
    $booking = Booking::factory()->ownedBy(userWithRole('agent'))->stage(BookingStage::Issued)->create();
    $admin = actingAsRole('creator', ['name' => 'Portal Admin']);
    $url = route('sales.bookings.stage', $booking->id);

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertSee('Move back to Booking')->assertSee('Move to Clear');

    foreach (['clear', 'issued', 'booking'] as $stage) {
        $this->post($url, ['stage' => $stage])->assertSessionHasNoErrors()->assertRedirect(route('sales.bookings.show', $booking->id));
        expect($booking->fresh()->stage->value)->toBe($stage);
    }

    expect($booking->stageLogs()->pluck('user_id')->all())->toBe([$admin->id, $admin->id, $admin->id]);
    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertSee('Issued → Clear')->assertSee('Portal Admin');
})->group('BKG-19');

test('anyone who can view a booking adds notes, shown with author and date on the booking and the list', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $this->post(route('sales.bookings.notes', $booking->id), ['body' => 'Customer asked for an aisle seat'])
        ->assertRedirect(route('sales.bookings.show', $booking->id).'#tab-notes');
    $this->post(route('sales.bookings.notes', $booking->id), ['body' => ''])->assertSessionHasErrors('body');

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertSee('Customer asked for an aisle seat')->assertSee($agent->name);
    $this->get(route('sales.bookings.index'))->assertOk()->assertSee($agent->name.', '.fmt_date(now()), false)->assertSee('Customer asked for an aisle');

    $agent->forceFill(['reports_to_id' => actingAsRole('team-manager')->id])->save();
    $this->post(route('sales.bookings.notes', $booking->id), ['body' => 'Checked by accounts'])->assertRedirect();
    expect($booking->notes()->count())->toBe(2);

    $this->actingAs(userWithRole('agent'));
    $this->assertDenied($this->post(route('sales.bookings.notes', $booking->id), ['body' => 'Not my file']));
    expect($booking->notes()->count())->toBe(2);
})->group('NOT-01', 'SEC-08');

test('the latest note is shown under every booking, newest first, with author and date', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()
        ->assertSee('id="latest-note"', false)->assertSee('No notes yet.')->assertSee('Add a note');
    $this->get(route('sales.bookings.index'))->assertOk()->assertSee('No notes yet');

    $this->travelTo(now()->subDay());
    $booking->notes()->create(['body' => 'Older note about the baggage', 'user_id' => $agent->id]);
    $this->travelBack();
    $booking->notes()->create(['body' => 'Customer confirmed the new dates', 'user_id' => $agent->id]);

    $response = $this->get(route('sales.bookings.show', $booking->id))->assertOk();
    $latest = str($response->getContent())->betweenFirst('id="latest-note"', '</section>');

    expect((string) $latest)->toContain('Customer confirmed the new dates')
        ->toContain($agent->name)
        ->toContain('All notes (2)')
        ->not->toContain('Older note about the baggage');
})->group('NOT-01');

test('airline segments are shown on the detail page, copied by duplicate file and audited', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['airline_segments' => "EK 004 LHR-DXB 21:30\nEK 600 DXB-KHI 03:10"]);

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertSee('EK 004 LHR-DXB 21:30')->assertSee('EK 600 DXB-KHI 03:10');

    $this->post(route('sales.bookings.duplicate', $booking->id));
    $copy = Booking::query()->latest('id')->firstOrFail();
    expect($copy->id)->not->toBe($booking->id)->and($copy->airline_segments)->toBe($booking->airline_segments);

    $booking->update(['airline_segments' => 'EK 001 LHR-DXB']);
    expect(AuditLog::query()->where('auditable_type', Booking::class)->where('auditable_id', $booking->id)->where('event', 'updated')->get()
        ->contains(fn (AuditLog $entry): bool => array_key_exists('airline_segments', $entry->new_values ?? [])))->toBeTrue();
})->group('SEG-02', 'SEG-04');

test('the booking page and its edit form move the stage; the list only shows Edit, Invoice and Payments', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $stageUrl = route('sales.bookings.stage', $booking->id);

    $this->get(route('sales.bookings.index'))->assertOk()
        ->assertSeeInOrder(['Invoice', 'Customer', 'Departure', 'Return', 'Sale', 'Profit', 'Received', 'Remaining', 'Due date'])
        ->assertSee(route('sales.bookings.edit', $booking->id), false)
        ->assertSee(route('sales.bookings.invoice', $booking->id), false)
        ->assertSee(route('sales.bookings.show', $booking->id).'#tab-payments', false)
        ->assertDontSee($stageUrl, false)
        ->assertDontSee(route('sales.bookings.duplicate', $booking->id), false)
        ->assertDontSee('>View</a>', false);
    foreach (['show', 'edit'] as $page) {
        $this->get(route('sales.bookings.'.$page, $booking->id))->assertOk()
            ->assertSee($stageUrl, false)->assertSee('To Issued')
            ->assertSee(route('sales.bookings.duplicate', $booking->id), false)
            ->assertSee('#tab-notes', false)->assertSee('#tab-payments', false);
    }

    $this->from(route('sales.bookings.edit', $booking->id))->post($stageUrl, ['stage' => 'issued'])
        ->assertRedirect(route('sales.bookings.show', $booking->id));
    expect($booking->fresh()->stage)->toBe(BookingStage::Issued);
})->group('BKG-01', 'BKG-16');

test('the list is searched column by column', function () {
    $agent = actingAsRole('agent');
    Booking::factory()->ownedBy($agent)->create(['invoice_no' => 'YFHL901', 'customer_name' => 'First Person', 'departure_date' => '2027-03-01', 'return_date' => '2027-03-20', 'due_date' => '2027-02-01', 'remaining' => '100.00']);
    Booking::factory()->ownedBy($agent)->create(['invoice_no' => 'YFHL902', 'customer_name' => 'Second Person', 'departure_date' => '2027-06-01', 'return_date' => '2027-06-20', 'due_date' => '2027-05-01', 'remaining' => '0.00']);

    foreach ([
        ['invoice' => '901'], ['customer' => 'first'], ['departure_to' => '2027-04-01'], ['return_to' => '2027-04-01'],
        ['due_from' => '2027-01-01', 'due_to' => '2027-03-01'], ['remaining' => 'due'],
    ] as $search) {
        $this->get(route('sales.bookings.index', $search))->assertOk()->assertSee('First Person')->assertDontSee('Second Person');
    }
})->group('BKG-17');

test('the list shows the agent of each booking, filters by agent and sorts by agent name', function () {
    actingAsRole('creator');
    $zara = userWithRole('agent', ['name' => 'Zara Agent']);
    $adam = userWithRole('agent', ['name' => 'Adam Agent']);
    Booking::factory()->ownedBy($zara)->create(['customer_name' => 'First Person']);
    Booking::factory()->ownedBy($adam)->create(['customer_name' => 'Second Person']);

    $this->get(route('sales.bookings.index', ['agent' => $zara->id]))->assertOk()
        ->assertSee('<td>Zara Agent</td>', false)->assertDontSee('<td>Adam Agent</td>', false)
        ->assertSee('First Person')->assertDontSee('Second Person');
    $this->get(route('sales.bookings.index', ['sort' => 'agent', 'dir' => 'asc']))->assertOk()->assertSeeInOrder(['Second Person', 'First Person']);
    $this->get(route('sales.bookings.index', ['sort' => 'agent', 'dir' => 'desc']))->assertOk()->assertSeeInOrder(['First Person', 'Second Person']);

    // An agent sees only their own files, so there is nobody to choose from.
    $this->actingAs($adam)->get(route('sales.bookings.index'))->assertOk()->assertSee('Second Person')->assertDontSee('name="agent"', false);
})->group('BKG-16', 'BKG-17');

test('issued and clear bookings are locked for everyone except the creator', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create();

    $this->assertDenied($this->get(route('sales.bookings.edit', $booking->id)));
    $this->assertDenied($this->put(route('sales.bookings.update', $booking->id), bookingInput(['customer_name' => 'Changed', 'received_now' => null, 'payment_source' => null])));
    expect($booking->fresh()->customer_name)->not->toBe('Changed');

    // Payments and notes are still allowed.
    $this->post(route('sales.bookings.notes', $booking->id), ['body' => 'Ticket issued'])->assertRedirect();
    $this->post(route('sales.payments.store', $booking->id), ['amount' => '50', 'currency' => 'GBP', 'paid_at' => company_today()->toDateString(), 'method' => 'bank_transfer', 'source' => 'bank_transfer'])
        ->assertSessionHasNoErrors();
    expect($booking->fresh()->received_total)->toBe('50.00');

    actingAsRole('creator');
    $this->get(route('sales.bookings.edit', $booking->id))->assertOk();
})->group('BKG-03');

test('editing replaces the passengers and recomputes the money', function () {
    $agent = actingAsRole('agent');
    $this->post(route('sales.bookings.store'), bookingInput())->assertSessionHasNoErrors();
    $booking = Booking::query()->firstOrFail();

    $this->put(route('sales.bookings.update', $booking->id), bookingInput([
        'passengers_count' => 1,
        'passengers' => [['title' => 'mr', 'first_name' => 'Imran', 'surname' => 'Ali', 'date_of_birth' => '1985-04-02', 'fare' => '700', 'card_charges_deduction' => '10']],
        'received_now' => null,
        'payment_source' => null,
    ]))->assertSessionHasNoErrors()->assertRedirect(route('sales.bookings.show', $booking->id));

    $fresh = $booking->fresh('passengers');
    expect($fresh->passengers)->toHaveCount(1)
        ->and($fresh->sale_price)->toBe('700.00')
        ->and($fresh->profit)->toBe('40.00')
        ->and($fresh->received_total)->toBe('300.00')
        ->and($fresh->remaining)->toBe('400.00')
        ->and($fresh->invoice_no)->toBe('YFHL1');
})->group('BKG-11', 'BKG-14');

test('duplicate file copies the trip but not money, notes, documents or e-tickets', function () {
    $agent = actingAsRole('agent');
    $this->post(route('sales.bookings.store'), bookingInput())->assertSessionHasNoErrors();
    $original = Booking::query()->firstOrFail();
    $original->passengers()->first()->update(['eticket_number' => '123-4567890']);
    $original->notes()->create(['body' => 'Private note', 'user_id' => $agent->id]);

    $response = $this->post(route('sales.bookings.duplicate', $original->id));
    $copy = Booking::query()->where('id', '!=', $original->id)->firstOrFail();
    $response->assertRedirect(route('sales.bookings.edit', $copy->id));

    expect($copy->invoice_no)->toBe('YFHL2')
        ->and($copy->duplicated_from_id)->toBe($original->id)
        ->and($copy->stage)->toBe(BookingStage::Booking)
        ->and($copy->created_by)->toBe($agent->id)
        ->and($copy->pnr)->toBe($original->pnr)
        ->and($copy->airline_segments)->toBe($original->airline_segments)
        ->and($copy->flight_details)->toBe($original->flight_details)
        ->and($copy->sale_price)->toBe('800.00')
        ->and($copy->received_total)->toBe('0.00')
        ->and($copy->payments()->count())->toBe(0)
        ->and($copy->notes()->count())->toBe(0)
        ->and($copy->documents()->count())->toBe(0)
        ->and($copy->passengers()->count())->toBe(2)
        ->and($copy->passengers()->whereNotNull('eticket_number')->count())->toBe(0);

    $this->get(route('sales.bookings.edit', $copy->id))->assertOk()->assertSee('Duplicated from YFHL1');
    $this->assertDatabaseHas('audit_logs', ['event' => 'duplicated', 'booking_id' => $copy->id]);
})->group('DUP-01', 'DUP-02', 'DUP-03', 'DUP-04', 'DUP-05');

test('deleting a booking is a soft delete and its number is retired', function () {
    actingAsRole('creator');
    $booking = Booking::factory()->create();

    $this->get(route('sales.bookings.delete', $booking->id))->assertOk()->assertSee('never be given to another booking');
    $this->delete(route('sales.bookings.destroy', $booking->id))->assertRedirect(route('sales.bookings.index'));
    $this->assertSoftDeleted('bookings', ['id' => $booking->id]);

    $next = Booking::factory()->create();
    expect($next->invoice_seq)->toBeGreaterThan($booking->invoice_seq);
    $this->assertDatabaseHas('audit_logs', ['event' => 'deleted', 'auditable_label' => $booking->invoice_no]);
})->group('INV-02', 'INV-04');

test('an agent never reaches another agent\'s booking', function () {
    $agent = actingAsRole('agent');
    $other = Booking::factory()->ownedBy(userWithRole('agent'))->create(['customer_name' => 'Somebody Else']);
    $mine = Booking::factory()->ownedBy($agent)->create(['customer_name' => 'My Customer']);

    $this->get(route('sales.bookings.index'))->assertOk()->assertSee('My Customer')->assertDontSee('Somebody Else');
    $this->assertDenied($this->get(route('sales.bookings.show', $other->id)));
    $this->assertDenied($this->post(route('sales.bookings.duplicate', $other->id)));
    $this->assertDenied($this->post(route('sales.bookings.stage', $other->id), ['stage' => 'issued']));
    $this->assertDenied($this->get(route('sales.payments.create', $other->id)));
    $this->get(route('sales.bookings.show', $mine->id))->assertOk();
})->group('SEC-08', 'ROL-02');

test('a team leader sees the team\'s bookings and a manager sees all', function () {
    $leader = userWithRole('team-leader');
    $member = User::factory()->reportsTo($leader)->create();
    $teamBooking = Booking::factory()->ownedBy($member)->create(['customer_name' => 'Team Customer']);
    $outside = Booking::factory()->ownedBy(userWithRole('agent'))->create(['customer_name' => 'Outside Customer']);

    $this->actingAs($leader);
    $this->get(route('sales.bookings.index'))->assertSee('Team Customer')->assertDontSee('Outside Customer');
    $this->get(route('sales.bookings.show', $teamBooking->id))->assertOk();

    actingAsRole('creator');
    $this->get(route('sales.bookings.index'))->assertSee('Team Customer')->assertSee('Outside Customer');
})->group('ROL-02');

test('lists filter by stage, search finds segments and e-tickets, and export works', function () {
    $agent = actingAsRole('agent');
    $issued = Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['customer_name' => 'Issued Person', 'airline_segments' => 'EK 612 DXB-ISB']);
    Booking::factory()->ownedBy($agent)->create(['customer_name' => 'New Person']);
    $issued->passengers()->first()->update(['eticket_number' => '176-1234567890']);

    $this->get(route('sales.bookings.index', ['list' => 'issued']))->assertSee('Issued Person')->assertDontSee('New Person');
    $this->get(route('sales.bookings.index', ['list' => 'new']))->assertSee('New Person')->assertDontSee('Issued Person');
    $this->get(route('sales.bookings.index', ['q' => 'EK 612']))->assertSee('Issued Person')->assertDontSee('New Person');
    $this->get(route('sales.bookings.index', ['q' => '176-1234567890']))->assertSee('Issued Person')->assertDontSee('New Person');

    $csv = $this->get(route('sales.bookings.export', ['list' => 'view']))->assertOk()->streamedContent();
    expect($csv)->toContain('Issued Person')->toContain('New Person');
})->group('LST-01', 'LST-02', 'LST-03', 'LST-04', 'SEG-03');

test('the flight reminder list and red badge cover exactly 1 to 3 days ahead', function () {
    $agent = actingAsRole('agent');
    foreach ([0, 1, 2, 3, 4] as $days) {
        Booking::factory()->ownedBy($agent)->departingInDays($days)->create(['customer_name' => "Departs in {$days}"]);
    }
    Booking::factory()->ownedBy($agent)->departingInDays(2)->stage(BookingStage::Clear)->create(['customer_name' => 'Cleared trip']);

    $this->get(route('sales.bookings.index', ['list' => 'reminder']))
        ->assertSee('Departs in 1')->assertSee('Departs in 2')->assertSee('Departs in 3')
        ->assertDontSee('Departs in 0')->assertDontSee('Departs in 4')->assertDontSee('Cleared trip');

    $this->getJson(route('sales.bookings.badge'))->assertOk()->assertExactJson(['count' => 3]);

    Settings::set('reminder_max_days', 4);
    $this->getJson(route('sales.bookings.badge'))->assertExactJson(['count' => 4]);
})->group('REM-01', 'SET-01');

test('the booking detail shows every tab', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $response = $this->get(route('sales.bookings.show', $booking->id))->assertOk();
    foreach (['Overview', 'Passengers', 'Payments', 'Notes', 'Documents', 'Drafts', 'Follow-ups', 'History', 'Customer history'] as $tab) {
        $response->assertSee($tab);
    }
    $response->assertSee('boarding-pass', false)->assertSee($booking->invoice_no);
})->group('BKG-10');

test('the Creator deletes a payment with one click on Delete', function () {
    actingAsRole('creator');
    $booking = Booking::factory()->create();
    $payment = BookingPayment::factory()->create(['booking_id' => $booking->id]);

    // A normal button: no press-and-hold script stands between the click and the form.
    $this->get(route('sales.payments.delete', $payment->id))->assertOk()
        ->assertSee(route('sales.payments.destroy', $payment->id), false)->assertDontSee('hold-button', false);
    $this->delete(route('sales.payments.destroy', $payment->id))->assertRedirect();

    expect(BookingPayment::query()->find($payment->id))->toBeNull();
})->group('PAY-07');
