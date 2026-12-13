<?php

use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\BookingPassenger;
use App\Models\DraftType;
use App\Models\FollowUp;
use App\Models\Setting;
use App\Models\User;
use App\Services\Booking\DraftService;
use App\Services\Invoice\InvoiceDocument;
use App\Support\Branding;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;

/*
| The customer's invoice, and giving a file to another agent.
*/

test('the invoice shows the customer what they pay and never the supplier cost or the profit', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create([
        'invoice_no' => 'YFHL601', 'customer_name' => 'Invoice Person', 'baggage' => '2 x 23kg',
        'sale_price' => '812.00', 'supplier_cost_amount' => '655.43', 'supplier_cost_gbp' => '655.43', 'profit' => '156.57',
        'received_total' => '312.00', 'remaining' => '500.00',
    ]);

    $this->get(route('sales.bookings.invoice', $booking->id))->assertOk()
        ->assertSee('YFHL601')->assertSee('Invoice Person')->assertSee('2 x 23kg')
        ->assertSee('GBP 812.00')->assertSee('GBP 500.00')
        ->assertSee('Booking Terms & Conditions')
        ->assertSee(Branding::logo(), false)
        ->assertSee('£75 per person will be charged if you cancel your reservation before ticket issuance')
        ->assertSee('We advise you to read our complete terms and conditions mentioned on our website.')
        ->assertSee(route('sales.bookings.invoice-pdf', $booking->id), false)
        ->assertDontSee('655.43')->assertDontSee('156.57');

    $this->get(route('sales.bookings.invoice-pdf', $booking->id))->assertOk()
        ->assertHeader('content-type', 'application/pdf')->assertDownload('invoice-YFHL601.pdf');
})->group('INV-05');

test('the invoice prints the baggage typed on the booking and nothing made up when there is none', function () {
    $agent = actingAsRole('agent');
    $with = Booking::factory()->ownedBy($agent)->create(['baggage' => '2 pieces']);
    $without = Booking::factory()->ownedBy($agent)->create(['baggage' => null]);
    $label = '<span class="label">Baggage</span>';

    $this->get(route('sales.bookings.invoice', $with->id))->assertOk()->assertSee($label.'2 pieces', false);
    $this->get(route('sales.bookings.invoice', $without->id))->assertOk()->assertDontSee($label, false)->assertDontSee('As per ticket');
})->group('INV-05');

test('the invoice of another agent\'s booking is refused', function () {
    actingAsRole('agent');
    $other = Booking::factory()->ownedBy(userWithRole('agent'))->create();

    $this->assertDenied($this->get(route('sales.bookings.invoice', $other->id)));
    $this->assertDenied($this->get(route('sales.bookings.invoice-pdf', $other->id)));
})->group('INV-05', 'SEC-08');

test('the terms come from Settings and the age group from the date of birth', function () {
    Settings::set('invoice_terms', "## Our rule\nTickets are final.");
    $booking = Booking::factory()->create(['departure_date' => '2027-01-10']);
    $booking->passengers()->delete();
    foreach (['1990-01-01' => 'Adult', '2020-01-01' => 'Child', '2026-06-01' => 'Infant'] as $born => $group) {
        $groups[BookingPassenger::factory()->for($booking)->create(['date_of_birth' => $born])->id] = $group;
    }

    $data = app(InvoiceDocument::class)->data($booking->fresh());

    expect($data['ageGroups'])->toBe($groups)
        ->and($data['terms'])->toBe([['heading' => 'Our rule', 'paragraphs' => ['Tickets are final.']]]);
})->group('INV-05', 'SET-01');

test('the terms are printed even when the setting was never saved', function () {
    Setting::query()->where('key', 'invoice_terms')->delete();
    Settings::flush();

    $terms = app(InvoiceDocument::class)->data(Booking::factory()->create())['terms'];

    expect(array_column($terms, 'heading'))->toContain('Advance Partial Payment', 'Very Important');
})->group('INV-05', 'SET-01');

test('the PDF only fetches airline logos from the known converters', function () {
    Http::preventStrayRequests();
    Http::fake(['www.pnrconverter.com/*' => Http::response('', 500)]);
    $booking = Booking::factory()->create(['flight_details' => '<img src="https://evil.example.test/airlines/x.png"><p>Mon, 14 Dec 2026 - ET719 - 7h</p><img src="https://www.pnrconverter.com/images/airlines/et.png"><p>Tue, 15 Dec 2026 - ET720 - 7h</p>']);

    $data = app(InvoiceDocument::class)->data($booking, embedImages: true);

    expect(array_column($data['items'], 'logo'))->toBe(['', '']);
    Http::assertSentCount(1);
})->group('INV-05', 'SEC-01');

test('a manager gives a file to another agent with its drafts and open calls', function () {
    $leader = actingAsRole('team-leader');
    $from = User::factory()->reportsTo($leader)->create(['name' => 'Agent From']);
    $to = User::factory()->reportsTo($leader)->create(['name' => 'Agent To']);
    $outsider = userWithRole('agent');
    $booking = Booking::factory()->ownedBy($from)->create();
    $draft = app(DraftService::class)->create($booking, DraftType::query()->where('slug', DraftType::DATE_CHANGE)->firstOrFail(), [], null, $from);
    $open = FollowUp::query()->create(['booking_id' => $booking->id, 'type' => 'payment_call', 'assigned_to' => $from->id, 'scheduled_at' => now()->addDay()]);
    $done = FollowUp::query()->create(['booking_id' => $booking->id, 'type' => 'payment_call', 'assigned_to' => $from->id, 'scheduled_at' => now()->subDay(), 'completed_at' => now()]);

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertSee('Assign file')->assertSee('Agent To');
    $this->post(route('sales.bookings.assign', $booking->id), ['agent_id' => $outsider->id])->assertSessionHasErrors('agent_id');
    $this->post(route('sales.bookings.assign', $booking->id), ['agent_id' => $to->id])
        ->assertSessionHasNoErrors()->assertRedirect(route('sales.bookings.show', $booking->id));

    expect($booking->fresh()->created_by)->toBe($to->id)
        ->and(BookingDraft::query()->find($draft->id)->created_by)->toBe($to->id)
        ->and($open->fresh()->assigned_to)->toBe($to->id)
        ->and($done->fresh()->assigned_to)->toBe($from->id)
        ->and($to->notifications()->firstOrFail()->data['title'])->toBe('File assigned to you');
    $this->assertDatabaseHas('audit_logs', ['event' => 'assigned', 'booking_id' => $booking->id]);
})->group('BKG-18');

test('the agent can also be changed on the edit form', function () {
    actingAsRole('creator');
    $to = userWithRole('agent', ['name' => 'Agent To']);
    $booking = Booking::factory()->create();

    $this->get(route('sales.bookings.edit', $booking->id))->assertOk()->assertSee('name="agent_id"', false)->assertSee('Agent To');
})->group('BKG-18');

test('an agent who only sees their own files cannot give one away', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $this->get(route('sales.bookings.show', $booking->id))->assertOk()->assertDontSee('Assign file');
    $this->post(route('sales.bookings.assign', $booking->id), ['agent_id' => userWithRole('agent')->id])->assertSessionHasErrors('agent_id');
    expect($booking->fresh()->created_by)->toBe($agent->id);
})->group('BKG-18');
