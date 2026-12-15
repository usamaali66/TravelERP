<?php

use App\Enums\BookingStage;
use App\Enums\DraftStatus;
use App\Http\Controllers\Sales\DraftTypeController;
use App\Http\Requests\SaveDraftTypeRequest;
use App\Mail\DraftMail;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\BookingPassenger;
use App\Models\DraftType;
use App\Services\Booking\DraftLetter;
use App\Services\Booking\DraftService;
use Illuminate\Support\Facades\Mail;

/*
| Booking drafts (section 11).
*/

function dateChangeType(): DraftType
{
    return DraftType::query()->where('slug', DraftType::DATE_CHANGE)->firstOrFail();
}

test('the two draft types are seeded', function () {
    expect(DraftType::query()->pluck('slug')->sort()->values()->all())->toBe(['date-change', 'e-ticket'])
        ->and(collect(dateChangeType()->fields())->pluck('key')->all())->toContain('new_departure_date', 'fare_difference', 'supplier_reply');
})->group('DRF-01');

test('agents cannot create or edit draft types; the creator can', function () {
    actingAsRole('agent');
    $this->assertDenied($this->get(route('sales.draft-types.create')));
    $this->assertDenied($this->post(route('sales.draft-types.store'), ['name' => 'Refund draft', 'fields_text' => 'amount | Amount | number']));

    actingAsRole('creator');
    $this->post(route('sales.draft-types.store'), ['name' => 'Refund draft', 'is_active' => '1', 'fields_text' => "amount | Amount | number | required\nreason | Reason | select:Illness,Visa,Other"])
        ->assertSessionHasNoErrors();

    $type = DraftType::query()->where('name', 'Refund draft')->firstOrFail();
    expect($type->slug)->toBe('refund-draft')
        ->and($type->fields()[0])->toBe(['key' => 'amount', 'label' => 'Amount', 'type' => 'number', 'required' => true])
        ->and($type->fields()[1]['options'])->toBe(['Illness', 'Visa', 'Other']);

    $this->post(route('sales.draft-types.store'), ['name' => 'Bad', 'fields_text' => 'Not A Key | Label | weird'])->assertSessionHasErrors('fields_text');
})->group('DRF-01');

test('an agent creates a draft on their own booking with a never-reused number', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['departure_date' => '2026-12-01']);

    $this->get(route('sales.drafts.create', ['booking' => $booking->id, 'type' => dateChangeType()->id]))->assertOk()->assertSee('2026-12-01', false);

    $this->post(route('sales.drafts.store'), [
        'booking_id' => $booking->id,
        'draft_type_id' => dateChangeType()->id,
        'data' => ['old_departure_date' => '2026-12-01', 'new_departure_date' => '2026-12-08', 'change_fee' => '45'],
    ])->assertSessionHasNoErrors();

    $draft = BookingDraft::query()->firstOrFail();
    expect($draft->draft_no)->toBe('DR-000001')
        ->and($draft->status)->toBe(DraftStatus::Draft)
        ->and($draft->value('change_fee'))->toBe('45')
        ->and($draft->created_by)->toBe($agent->id);

    $draft->delete();
    $this->post(route('sales.drafts.store'), ['booking_id' => $booking->id, 'draft_type_id' => dateChangeType()->id, 'data' => ['old_departure_date' => '2026-12-01', 'new_departure_date' => '2026-12-09']]);
    expect(BookingDraft::query()->firstOrFail()->draft_no)->toBe('DR-000002');
})->group('DRF-02', 'DRF-03');

test('a new draft can be started from the drafts page by choosing the booking and the type', function () {
    $agent = actingAsRole('agent');
    Booking::factory()->ownedBy($agent)->create(['invoice_no' => 'YFHL501']);
    Booking::factory()->ownedBy(userWithRole('agent'))->create(['invoice_no' => 'YFHL502']);

    $this->get(route('sales.drafts.index'))->assertOk()->assertSee(route('sales.drafts.create'), false);
    $this->get(route('sales.drafts.create'))->assertOk()->assertSee('YFHL501')->assertSee('Date change draft')->assertDontSee('YFHL502');

    DraftType::query()->update(['is_active' => false]);
    $this->get(route('sales.drafts.create'))->assertOk()->assertSee('There is no active draft type');
})->group('DRF-08');

test('the date-change draft writes the customer confirmation from the booking and the new date', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['invoice_no' => 'YFHL503']);
    $booking->passengers()->delete();
    BookingPassenger::factory()->for($booking)->create(['title' => 'mr', 'first_name' => 'Test', 'middle_name' => null, 'surname' => 'Person', 'eticket_number' => '157-1234567890']);

    $page = $this->get(route('sales.drafts.create', ['booking' => $booking->id, 'type' => dateChangeType()->id]))->assertOk()
        ->assertSee('Test Person, confirm that I agree that my issued ticket 157-1234567890')
        ->assertSee('{new_travel_dates}');
    $letter = $page->viewData('draft')->value('confirmation');

    $this->post(route('sales.drafts.store'), ['booking_id' => $booking->id, 'draft_type_id' => dateChangeType()->id, 'data' => [
        'old_departure_date' => '2026-12-01', 'new_departure_date' => '2026-12-08', 'confirmation' => $letter,
    ]])->assertSessionHasNoErrors();
    $draft = BookingDraft::query()->firstOrFail();

    $this->get(route('sales.drafts.show', $draft->id))->assertOk()
        ->assertSee('as per invoice YFHL503')->assertSee('My new travel date is '.fmt_date('2026-12-08').'.')->assertDontSee('{new_travel_dates}');
    $this->get(route('sales.drafts.print', $draft->id))->assertOk()->assertHeader('content-type', 'application/pdf');

    // A later change of the date also changes the letter.
    $this->put(route('sales.drafts.update', $draft->id), ['data' => [...$draft->data, 'new_departure_date' => '2026-12-09', 'new_return_date' => '2026-12-30']])->assertSessionHasNoErrors();
    expect(DraftLetter::text($draft->fresh(), 'confirmation'))
        ->toContain(fmt_date('2026-12-09').' (departure) and '.fmt_date('2026-12-30').' (return)');
})->group('DRF-08');

test('a letter field survives an edit of the draft type', function () {
    $fields = dateChangeType()->fields();

    expect(SaveDraftTypeRequest::parse(DraftTypeController::toText($fields)))->toEqual($fields);
})->group('DRF-01', 'DRF-08');

test('internal notes stay out of the e-mail and the PDF', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $draft = app(DraftService::class)->create($booking, dateChangeType(), ['old_departure_date' => '2026-01-01', 'new_departure_date' => '2026-02-01'], 'Only for the office', $agent);

    $this->get(route('sales.drafts.show', $draft->id))->assertSee('Only for the office');
    expect((new DraftMail($draft))->render())->not->toContain('Only for the office')
        ->and(view('pdf.draft', ['draft' => $draft])->render())->not->toContain('Only for the office');
})->group('DRF-06');

test('required draft fields are validated', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();

    $this->post(route('sales.drafts.store'), ['booking_id' => $booking->id, 'draft_type_id' => dateChangeType()->id, 'data' => ['old_departure_date' => '2026-12-01']])
        ->assertSessionHasErrors('data.new_departure_date');
})->group('DRF-03');

test('an agent cannot create a draft on another agent\'s booking', function () {
    actingAsRole('agent');
    $other = Booking::factory()->ownedBy(userWithRole('agent'))->create();

    $this->assertDenied($this->post(route('sales.drafts.store'), ['booking_id' => $other->id, 'draft_type_id' => dateChangeType()->id, 'data' => ['old_departure_date' => '2026-12-01', 'new_departure_date' => '2026-12-02']]));
    expect(BookingDraft::query()->count())->toBe(0);
})->group('DRF-03', 'SEC-08');

test('applying a date-change draft updates the booking dates in one go', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['departure_date' => '2026-12-01', 'return_date' => '2026-12-20', 'flight_type' => 'round']);
    $this->post(route('sales.drafts.store'), ['booking_id' => $booking->id, 'draft_type_id' => dateChangeType()->id, 'data' => [
        'old_departure_date' => '2026-12-01', 'new_departure_date' => '2026-12-05', 'new_return_date' => '2026-12-24',
    ]]);
    $draft = BookingDraft::query()->firstOrFail();

    $this->post(route('sales.drafts.apply', $draft->id))->assertSessionHasNoErrors()->assertRedirect(route('sales.drafts.show', $draft->id));

    $booking->refresh();
    expect($booking->departure_date->toDateString())->toBe('2026-12-05')
        ->and($booking->return_date->toDateString())->toBe('2026-12-24')
        ->and($draft->fresh()->status)->toBe(DraftStatus::Applied);
    $this->assertDatabaseHas('audit_logs', ['event' => 'applied', 'booking_id' => $booking->id]);

    // An applied draft cannot change any more.
    $this->post(route('sales.drafts.apply', $draft->id))->assertSessionHasErrors('draft');
    $this->post(route('sales.drafts.status', $draft->id), ['status' => 'sent'])->assertSessionHasErrors('draft');
})->group('DRF-04');

test('apply needs booking edit as well as draft update', function () {
    $user = actingAsRole('read-only');
    $booking = Booking::factory()->ownedBy($user)->create();
    $draft = app(DraftService::class)->create($booking, dateChangeType(), ['old_departure_date' => '2026-01-01', 'new_departure_date' => '2026-02-01'], null, $user);

    $this->assertDenied($this->post(route('sales.drafts.apply', $draft->id)));
    expect($draft->fresh()->status)->toBe(DraftStatus::Draft);
})->group('DRF-04', 'ROL-08');

test('e-ticket drafts are informational and cannot be applied', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['airline_segments' => 'PK 786 LHR-ISB']);
    $type = DraftType::query()->where('slug', 'e-ticket')->firstOrFail();

    $this->get(route('sales.drafts.create', ['booking' => $booking->id, 'type' => $type->id]))->assertOk()->assertSee('PK 786 LHR-ISB');
    $this->post(route('sales.drafts.store'), ['booking_id' => $booking->id, 'draft_type_id' => $type->id, 'data' => ['passenger_names' => 'Test Passenger']])->assertSessionHasNoErrors();
    $draft = BookingDraft::query()->firstOrFail();

    $this->post(route('sales.drafts.apply', $draft->id))->assertSessionHasErrors('draft');
})->group('DRF-01', 'DRF-04');

test('status moves through draft, sent and approved and every move is audited', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create();
    $draft = app(DraftService::class)->create($booking, dateChangeType(), ['old_departure_date' => '2026-01-01', 'new_departure_date' => '2026-02-01'], null, $agent);

    $this->post(route('sales.drafts.status', $draft->id), ['status' => 'sent'])->assertRedirect();
    $this->post(route('sales.drafts.status', $draft->id), ['status' => 'approved'])->assertRedirect();
    $this->post(route('sales.drafts.status', $draft->id), ['status' => 'applied'])->assertSessionHasErrors('status');

    expect($draft->fresh()->status)->toBe(DraftStatus::Approved)
        ->and(AuditLog::query()->where('auditable_type', $draft->getMorphClass())->where('auditable_id', $draft->id)->where('event', 'updated')->count())->toBe(2);
})->group('DRF-05', 'DRF-07');

test('a draft can be printed as PDF and e-mailed to the customer', function () {
    Mail::fake();
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['email' => 'customer@example.test']);
    $draft = app(DraftService::class)->create($booking, dateChangeType(), ['old_departure_date' => '2026-01-01', 'new_departure_date' => '2026-02-01'], null, $agent);

    $this->get(route('sales.drafts.print', $draft->id))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->post(route('sales.drafts.email', $draft->id))->assertRedirect();

    Mail::assertSent(DraftMail::class, fn ($mail) => $mail->hasTo('customer@example.test') && $mail->hasFrom('bookings@yourflighthub.co.uk'));
})->group('DRF-06');

test('the drafts section lists drafts in scope with filters', function () {
    $agent = actingAsRole('agent');
    $mine = app(DraftService::class)->create(Booking::factory()->ownedBy($agent)->create(), dateChangeType(), ['old_departure_date' => '2026-01-01', 'new_departure_date' => '2026-02-01'], null, $agent);
    $otherAgent = userWithRole('agent');
    $theirs = app(DraftService::class)->create(Booking::factory()->ownedBy($otherAgent)->create(), dateChangeType(), ['old_departure_date' => '2026-01-01', 'new_departure_date' => '2026-02-01'], null, $otherAgent);

    $this->get(route('sales.drafts.index'))->assertOk()->assertSee($mine->draft_no)->assertDontSee($theirs->draft_no);
    $this->get(route('sales.drafts.index', ['status' => 'sent']))->assertDontSee($mine->draft_no);
    $this->assertDenied($this->get(route('sales.drafts.show', $theirs->id)));
})->group('DRF-05', 'SEC-08');
