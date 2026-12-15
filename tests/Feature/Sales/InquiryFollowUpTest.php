<?php

use App\Enums\FollowUpStatus;
use App\Enums\InquiryStatus;
use App\Models\Booking;
use App\Models\FollowUp;
use App\Models\Inquiry;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Support\Settings;

/*
| Inquiries (public API, assignment, scope) and follow-ups (computed tags, overdue flagging).
*/

test('the public api needs the key, validates input and creates the inquiry', function () {
    $this->postJson(route('api.public.inquiries.store'), ['name' => 'Web Lead', 'email' => 'lead@example.test'])->assertForbidden();
    $this->postJson(route('api.public.inquiries.store'), ['name' => 'Web Lead', 'email' => 'lead@example.test'], ['X-Inquiry-Key' => 'wrong'])->assertForbidden();
    $this->postJson(route('api.public.inquiries.store'), ['name' => ''], ['X-Inquiry-Key' => 'test-inquiry-key'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'phone']);

    $this->postJson(route('api.public.inquiries.store'), [
        'name' => 'Web Lead', 'email' => 'lead@example.test', 'phone' => '+44 20 0000 0000', 'message' => 'Two tickets to Lahore', 'source_url' => 'https://yourflights.example/contact',
    ], ['X-Inquiry-Key' => 'test-inquiry-key'])->assertCreated()->assertJsonPath('status', 'received');

    $inquiry = Inquiry::query()->firstOrFail();
    expect($inquiry->status)->toBe(InquiryStatus::Intake)->and($inquiry->assigned_to)->toBeNull();
})->group('FUP-01', 'SEC-01');

test('the public api is throttled to 30 requests a minute', function () {
    foreach (range(1, 30) as $i) {
        $this->postJson(route('api.public.inquiries.store'), ['name' => 'Lead '.$i, 'email' => "l{$i}@example.test"], ['X-Inquiry-Key' => 'test-inquiry-key'])->assertCreated();
    }

    $this->postJson(route('api.public.inquiries.store'), ['name' => 'Too many', 'email' => 'x@example.test'], ['X-Inquiry-Key' => 'test-inquiry-key'])->assertStatus(429);
})->group('FUP-01');

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function inquiryInput(array $overrides = []): array
{
    return [
        'inquiry_date' => company_today()->toDateString(),
        'name' => 'Walk In Client',
        'phone' => '+44 7700 900111',
        'departure' => 'London Heathrow',
        'destination' => 'Lagos',
        'departure_date' => company_today()->addDays(40)->toDateString(),
        'return_date' => company_today()->addDays(60)->toDateString(),
        'message' => 'Two adults, morning flight.',
        'status' => 'intake',
        ...$overrides,
    ];
}

test('an agent adds an inquiry from the Inquiries page and keeps it as their own', function () {
    $agent = actingAsRole('agent');

    $this->get(route('sales.inquiries.index'))->assertOk()->assertSee('Add inquiry');
    $this->get(route('sales.inquiries.create'))->assertOk()
        ->assertSeeInOrder(['Client name', 'Mobile number', 'Departure', 'Destination', 'Departure date', 'Return date', 'Inquiry stage', 'Intake', 'Engaged', 'Converted', 'Comments']);
    $this->post(route('sales.inquiries.store'), inquiryInput())->assertSessionHasNoErrors()->assertRedirect(route('sales.inquiries.index'));

    $inquiry = Inquiry::query()->firstOrFail();
    expect($inquiry->assigned_to)->toBe($agent->id)
        ->and($inquiry->created_by)->toBe($agent->id)
        ->and($inquiry->status)->toBe(InquiryStatus::Intake)
        ->and($inquiry->route())->toBe('London Heathrow → Lagos');
    $this->get(route('sales.inquiries.index'))->assertSee('Walk In Client')->assertSee('+44 7700 900111')->assertSee('Lagos');
})->group('FUP-01', 'FUP-09');

test('a new inquiry needs the client, mobile number, route and departure date', function (string $field) {
    actingAsRole('agent');

    $this->post(route('sales.inquiries.store'), inquiryInput([$field => '']))->assertSessionHasErrors($field);

    expect(Inquiry::query()->count())->toBe(0);
})->with(['inquiry_date', 'name', 'phone', 'departure', 'destination', 'departure_date', 'status'])->group('FUP-09');

test('a team leader adds an inquiry for someone in the team only', function () {
    $leader = actingAsRole('team-leader');
    $member = User::factory()->reportsTo($leader)->create();

    $this->post(route('sales.inquiries.store'), inquiryInput(['assigned_to' => userWithRole('agent')->id]))->assertSessionHasErrors('assigned_to');
    $this->post(route('sales.inquiries.store'), inquiryInput(['assigned_to' => $member->id]))->assertSessionHasNoErrors();

    expect(Inquiry::query()->firstOrFail()->assigned_to)->toBe($member->id)
        ->and($member->notifications()->first()->data['kind'])->toBe(PortalNotification::INQUIRY_ASSIGNED);
})->group('FUP-03', 'FUP-09');

test('editing an inquiry saves its details and audits the change', function () {
    $agent = actingAsRole('agent');
    $inquiry = Inquiry::factory()->create(['assigned_to' => $agent->id, 'destination' => 'Lagos']);

    $this->put(route('sales.inquiries.update', $inquiry->id), inquiryInput(['destination' => 'Accra', 'status' => 'engaged']))->assertSessionHasNoErrors();

    expect($inquiry->fresh()->destination)->toBe('Accra')->and($inquiry->fresh()->status)->toBe(InquiryStatus::Engaged);
    $this->assertDatabaseHas('audit_logs', ['event' => 'updated', 'auditable_id' => $inquiry->id, 'user_id' => $agent->id]);
})->group('FUP-09');

test('the comments given with a new inquiry become its first note, from staff or the website', function () {
    $agent = actingAsRole('agent');

    $this->post(route('sales.inquiries.store'), inquiryInput(['message' => 'Wants a window seat']))->assertSessionHasNoErrors();
    $this->postJson(route('api.public.inquiries.store'), ['name' => 'Web Lead', 'email' => 'lead@example.test', 'message' => 'Two tickets to Lahore'], ['X-Inquiry-Key' => 'test-inquiry-key'])->assertCreated();
    $this->post(route('sales.inquiries.store'), inquiryInput(['name' => 'Quiet Client', 'message' => '']))->assertSessionHasNoErrors();

    $staff = Inquiry::query()->where('name', 'Walk In Client')->firstOrFail();
    expect($staff->notes()->sole()->only(['body', 'user_id']))->toBe(['body' => 'Wants a window seat', 'user_id' => $agent->id])
        ->and(Inquiry::query()->where('name', 'Web Lead')->firstOrFail()->notes()->sole()->user_id)->toBeNull()
        ->and(Inquiry::query()->where('name', 'Quiet Client')->firstOrFail()->notes()->count())->toBe(0);

    $this->get(route('sales.inquiries.edit', $staff->id))->assertOk()->assertDontSee('name="message"', false);
    $this->put(route('sales.inquiries.update', $staff->id), inquiryInput(['message' => 'Changed']))->assertSessionHasNoErrors();
    expect($staff->notes()->sole()->body)->toBe('Wants a window seat');
})->group('FUP-10');

test('notes are added to an inquiry and the latest shows in yellow under the client name, as on bookings', function () {
    $agent = actingAsRole('agent');
    $inquiry = Inquiry::factory()->create(['assigned_to' => $agent->id, 'name' => 'Note Client', 'message' => null]);

    $this->get(route('sales.inquiries.show', $inquiry->id))->assertOk()
        ->assertSeeInOrder(['Note Client', 'id="latest-note"', 'No notes yet.', 'Add a note', 'Travel details', 'id="inquiry-notes"'], false);
    $this->get(route('sales.inquiries.index'))->assertOk()->assertSee('No notes yet');

    $this->travelTo(now()->subDay());
    $inquiry->notes()->create(['body' => 'Called, no answer', 'user_id' => $agent->id]);
    $this->travelBack();
    $this->post(route('sales.inquiries.notes', $inquiry->id), ['body' => 'Client asked for a quote on Emirates'])->assertRedirect(route('sales.inquiries.show', $inquiry->id).'#inquiry-notes');
    $this->post(route('sales.inquiries.notes', $inquiry->id), ['body' => ''])->assertSessionHasErrors('body');

    $response = $this->get(route('sales.inquiries.show', $inquiry->id))->assertOk()->assertSeeInOrder(['Client asked for a quote on Emirates', 'Called, no answer']);
    $latest = (string) str($response->getContent())->betweenFirst('id="latest-note"', '</section>');
    expect($latest)->toContain('Client asked for a quote on Emirates')->toContain($agent->name)->toContain('All notes (2)')->not->toContain('Called, no answer');

    $this->get(route('sales.inquiries.index'))->assertSeeInOrder(['Note Client', 'Client asked for a quote on Emirates'])->assertDontSee('Called, no answer');
    $this->get(route('sales.inquiries.index', ['q' => 'Emirates']))->assertSee('Note Client');
})->group('FUP-10');

test('only someone who sees the inquiry can add a note to it', function () {
    $inquiry = Inquiry::factory()->create(['assigned_to' => userWithRole('agent')->id]);

    actingAsRole('agent');
    $this->assertDenied($this->post(route('sales.inquiries.notes', $inquiry->id), ['body' => 'Not my lead']));

    expect($inquiry->notes()->count())->toBe(1);
})->group('FUP-10', 'SEC-08');

test('converting an inquiry opens the booking form with its details filled in', function () {
    $agent = actingAsRole('agent');
    $inquiry = Inquiry::factory()->create(['assigned_to' => $agent->id, 'name' => 'Prefill Client', 'destination' => 'Accra Kotoka']);
    $foreign = Inquiry::factory()->create(['assigned_to' => userWithRole('agent')->id, 'name' => 'Foreign Client']);

    $this->get(route('sales.bookings.create', ['inquiry' => $inquiry->id]))->assertOk()->assertSee('value="Prefill Client"', false)->assertSee('Accra Kotoka');
    $this->get(route('sales.bookings.create', ['inquiry' => $foreign->id]))->assertOk()->assertDontSee('Foreign Client');
})->group('FUP-09');

test('an agent sees only inquiries assigned to them; a team leader sees the team and unassigned', function () {
    $leader = userWithRole('team-leader');
    $agent = User::factory()->reportsTo($leader)->create();
    $outsider = userWithRole('agent');
    Inquiry::query()->create(['name' => 'Agent Lead', 'status' => 'intake', 'assigned_to' => $agent->id]);
    Inquiry::query()->create(['name' => 'Free Lead', 'status' => 'intake']);
    $foreign = Inquiry::query()->create(['name' => 'Outsider Lead', 'status' => 'intake', 'assigned_to' => $outsider->id]);

    $this->actingAs($agent);
    $this->get(route('sales.inquiries.index'))->assertSee('Agent Lead')->assertDontSee('Free Lead')->assertDontSee('Outsider Lead');
    $this->assertDenied($this->get(route('sales.inquiries.show', $foreign->id)));

    $this->actingAs($leader);
    $this->get(route('sales.inquiries.index'))->assertSee('Agent Lead')->assertSee('Free Lead')->assertDontSee('Outsider Lead');
    $this->get(route('sales.inquiries.index', ['filter' => 'unassigned']))->assertSee('Free Lead')->assertDontSee('Agent Lead');

    actingAsRole('creator');
    $this->get(route('sales.inquiries.index'))->assertSee('Outsider Lead');
})->group('FUP-02', 'SEC-08');

test('a team leader assigns an inquiry; the agent is notified and it is audited', function () {
    $leader = actingAsRole('team-leader');
    $agent = User::factory()->reportsTo($leader)->create();
    $inquiry = Inquiry::query()->create(['name' => 'Free Lead', 'status' => 'intake']);

    $this->put(route('sales.inquiries.update', $inquiry->id), ['status' => 'intake', 'assigned_to' => $agent->id])->assertSessionHasNoErrors();

    $inquiry->refresh();
    expect($inquiry->assigned_to)->toBe($agent->id)
        ->and($inquiry->assigned_by)->toBe($leader->id)
        ->and($inquiry->status)->toBe(InquiryStatus::Engaged)
        ->and($agent->notifications()->count())->toBe(1)
        ->and($agent->notifications()->first()->data['kind'])->toBe(PortalNotification::INQUIRY_ASSIGNED);
    $this->assertDatabaseHas('audit_logs', ['event' => 'assigned', 'auditable_id' => $inquiry->id]);
})->group('FUP-03');

test('a team leader cannot assign outside their team and an agent cannot reassign', function () {
    $leader = actingAsRole('team-leader');
    $inquiry = Inquiry::query()->create(['name' => 'Free Lead', 'status' => 'intake']);

    $this->put(route('sales.inquiries.update', $inquiry->id), ['status' => 'intake', 'assigned_to' => userWithRole('agent')->id])->assertSessionHasErrors('assigned_to');

    $agent = actingAsRole('agent');
    $mine = Inquiry::query()->create(['name' => 'Mine', 'status' => 'intake', 'assigned_to' => $agent->id]);
    $this->put(route('sales.inquiries.update', $mine->id), ['status' => 'engaged', 'assigned_to' => userWithRole('agent')->id])->assertSessionHasErrors('assigned_to');

    // The agent can still move the status of their own inquiry.
    $this->put(route('sales.inquiries.update', $mine->id), ['status' => 'engaged'])->assertSessionHasNoErrors();
    expect($mine->fresh()->status)->toBe(InquiryStatus::Engaged)->and($mine->fresh()->assigned_to)->toBe($agent->id);
})->group('FUP-03');

test('follow-up status is computed: green completed, yellow pending, red overdue', function () {
    $agent = userWithRole('agent');
    $pending = FollowUp::query()->create(['type' => 'inquiry_call', 'assigned_to' => $agent->id, 'scheduled_at' => now()->addHour()]);
    $overdue = FollowUp::query()->create(['type' => 'inquiry_call', 'assigned_to' => $agent->id, 'scheduled_at' => now()->subHour()]);
    $done = FollowUp::query()->create(['type' => 'inquiry_call', 'assigned_to' => $agent->id, 'scheduled_at' => now()->subHour(), 'completed_at' => now()]);
    $oldDone = FollowUp::query()->create(['type' => 'inquiry_call', 'assigned_to' => $agent->id, 'scheduled_at' => now()->subDays(20), 'completed_at' => now()->subDays(10)]);

    expect($pending->status())->toBe(FollowUpStatus::Yellow)
        ->and($overdue->status())->toBe(FollowUpStatus::Red)
        ->and($done->status())->toBe(FollowUpStatus::Green)
        ->and(FollowUp::query()->withStatus('green')->count())->toBe(1)
        ->and(FollowUp::query()->withStatus('yellow')->count())->toBe(1)
        ->and(FollowUp::query()->withStatus('red')->count())->toBe(1);

    Settings::set('followup_green_days', 30);
    expect(FollowUp::query()->withStatus('green')->count())->toBe(2);
    expect($oldDone->status())->toBe(FollowUpStatus::Green);
})->group('FUP-04', 'FUP-05');

test('the follow-up page shows the three tags with words and counts, and filters by tag', function () {
    $agent = actingAsRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->create(['customer_name' => 'Late Payer']);
    FollowUp::query()->create(['booking_id' => $booking->id, 'type' => 'payment_call', 'assigned_to' => $agent->id, 'scheduled_at' => now()->subHour()]);

    $this->get(route('sales.followups.index'))->assertOk()->assertSee('Completed')->assertSee('Pending')->assertSee('Overdue')->assertSee($booking->invoice_no);
    $this->get(route('sales.followups.index', ['status' => 'green']))->assertOk()->assertDontSee($booking->invoice_no);
    $this->get(route('sales.bookings.index'))->assertSee('Follow-up status');
})->group('FUP-04', 'FUP-06');

test('an agent schedules and completes their own call', function () {
    $agent = actingAsRole('agent');
    $inquiry = Inquiry::query()->create(['name' => 'Lead', 'status' => 'intake', 'assigned_to' => $agent->id]);

    $this->post(route('sales.followups.store'), ['inquiry_id' => $inquiry->id, 'type' => 'inquiry_call', 'scheduled_at' => company_now()->addDay()->format('Y-m-d\TH:i')])
        ->assertRedirect(route('sales.inquiries.show', $inquiry->id));
    $followUp = FollowUp::query()->firstOrFail();
    expect($followUp->assigned_to)->toBe($agent->id)->and($followUp->status())->toBe(FollowUpStatus::Yellow);

    $this->post(route('sales.followups.complete', $followUp->id), ['outcome' => 'spoke'])->assertRedirect();
    expect($followUp->fresh()->status())->toBe(FollowUpStatus::Green)->and($followUp->fresh()->outcome)->toBe('spoke');
})->group('FUP-07');

test('an agent cannot assign a call to someone else; a leader can assign to the team', function () {
    $agent = actingAsRole('agent');
    $this->post(route('sales.followups.store'), ['type' => 'inquiry_call', 'assigned_to' => userWithRole('agent')->id, 'scheduled_at' => company_now()->addDay()->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('assigned_to');

    $leader = actingAsRole('team-leader');
    $member = User::factory()->reportsTo($leader)->create();
    $this->post(route('sales.followups.store'), ['type' => 'reminder_call', 'assigned_to' => $member->id, 'scheduled_at' => company_now()->addDay()->format('Y-m-d\TH:i')])
        ->assertSessionHasNoErrors();

    expect($member->notifications()->first()->data['kind'])->toBe(PortalNotification::FOLLOWUP_ASSIGNED);
})->group('FUP-07', 'FUP-08');

test('followups:flag-overdue notifies the agent and their manager once', function () {
    $leader = userWithRole('team-leader');
    $agent = User::factory()->reportsTo($leader)->create();
    FollowUp::query()->create(['type' => 'inquiry_call', 'assigned_to' => $agent->id, 'scheduled_at' => now()->subMinutes(10)]);
    FollowUp::query()->create(['type' => 'inquiry_call', 'assigned_to' => $agent->id, 'scheduled_at' => now()->addHour()]);

    $this->artisan('followups:flag-overdue')->expectsOutputToContain('1 follow-up(s) flagged')->assertSuccessful();
    $this->artisan('followups:flag-overdue')->expectsOutputToContain('nothing to do')->assertSuccessful();

    expect($agent->notifications()->count())->toBe(1)
        ->and($leader->notifications()->count())->toBe(1)
        ->and($agent->notifications()->first()->data['kind'])->toBe(PortalNotification::FOLLOWUP_OVERDUE);
})->group('FUP-06');

test('All lists every inquiry for management, and the agent filter narrows it to one agent', function () {
    actingAsRole('creator');
    [$first, $second] = [userWithRole('agent'), userWithRole('agent')];
    Inquiry::factory()->create(['name' => 'Lead Of First', 'assigned_to' => $first->id]);
    Inquiry::factory()->create(['name' => 'Lead Of Second', 'assigned_to' => $second->id]);
    Inquiry::factory()->create(['name' => 'Lead Of Nobody', 'assigned_to' => null]);

    $this->get(route('sales.inquiries.index', ['filter' => 'all']))->assertOk()
        ->assertSee('Lead Of First')->assertSee('Lead Of Second')->assertSee('Lead Of Nobody')->assertSee('All agents');

    $this->get(route('sales.inquiries.index', ['filter' => 'all', 'agent' => $second->id]))->assertOk()
        ->assertSee('Lead Of Second')->assertDontSee('Lead Of First')->assertDontSee('Lead Of Nobody');
})->group('FUP-11');

test('an agent has no agent filter and cannot use it to see someone else\'s inquiries', function () {
    $agent = actingAsRole('agent');
    $other = userWithRole('agent');
    Inquiry::factory()->create(['name' => 'Somebody Else', 'assigned_to' => $other->id]);

    $this->get(route('sales.inquiries.index', ['agent' => $other->id]))->assertOk()
        ->assertDontSee('Somebody Else')->assertDontSee('All agents');
})->group('FUP-11', 'SEC-08');

test('the number of passengers is saved with an inquiry and shown with it', function () {
    actingAsRole('agent');

    $this->post(route('sales.inquiries.store'), inquiryInput(['passengers_count' => 3]))->assertRedirect();
    $inquiry = Inquiry::query()->latest('id')->firstOrFail();
    expect($inquiry->passengers_count)->toBe(3);

    $this->get(route('sales.inquiries.show', $inquiry->id))->assertOk()->assertSeeInOrder(['Passengers', '3']);
    $this->get(route('sales.inquiries.index'))->assertOk()->assertSee('Passengers');

    $this->post(route('sales.inquiries.store'), inquiryInput(['passengers_count' => 0]))->assertSessionHasErrors('passengers_count');
})->group('FUP-12');
