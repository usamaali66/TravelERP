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
    expect($inquiry->status)->toBe(InquiryStatus::New)->and($inquiry->assigned_to)->toBeNull();
})->group('FUP-01', 'SEC-01');

test('the public api is throttled to 30 requests a minute', function () {
    foreach (range(1, 30) as $i) {
        $this->postJson(route('api.public.inquiries.store'), ['name' => 'Lead '.$i, 'email' => "l{$i}@example.test"], ['X-Inquiry-Key' => 'test-inquiry-key'])->assertCreated();
    }

    $this->postJson(route('api.public.inquiries.store'), ['name' => 'Too many', 'email' => 'x@example.test'], ['X-Inquiry-Key' => 'test-inquiry-key'])->assertStatus(429);
})->group('FUP-01');

test('inquiries are never created in the portal', function () {
    expect(app('router')->has('sales.inquiries.create'))->toBeFalse()
        ->and(app('router')->has('sales.inquiries.store'))->toBeFalse();
})->group('FUP-01');

test('an agent sees only inquiries assigned to them; a team leader sees the team and unassigned', function () {
    $leader = userWithRole('team-leader');
    $agent = User::factory()->reportsTo($leader)->create();
    $outsider = userWithRole('agent');
    Inquiry::query()->create(['name' => 'Agent Lead', 'status' => 'new', 'assigned_to' => $agent->id]);
    Inquiry::query()->create(['name' => 'Free Lead', 'status' => 'new']);
    $foreign = Inquiry::query()->create(['name' => 'Outsider Lead', 'status' => 'new', 'assigned_to' => $outsider->id]);

    $this->actingAs($agent);
    $this->get(route('sales.inquiries.index'))->assertSee('Agent Lead')->assertDontSee('Free Lead')->assertDontSee('Outsider Lead');
    $this->assertDenied($this->get(route('sales.inquiries.show', $foreign->id)));

    $this->actingAs($leader);
    $this->get(route('sales.inquiries.index'))->assertSee('Agent Lead')->assertSee('Free Lead')->assertDontSee('Outsider Lead');
    $this->get(route('sales.inquiries.index', ['filter' => 'unassigned']))->assertSee('Free Lead')->assertDontSee('Agent Lead');

    $this->actingAs(userWithRole('team-manager'));
    $this->get(route('sales.inquiries.index'))->assertSee('Outsider Lead');
})->group('FUP-02', 'SEC-08');

test('a team leader assigns an inquiry; the agent is notified and it is audited', function () {
    $leader = actingAsRole('team-leader');
    $agent = User::factory()->reportsTo($leader)->create();
    $inquiry = Inquiry::query()->create(['name' => 'Free Lead', 'status' => 'new']);

    $this->put(route('sales.inquiries.update', $inquiry->id), ['status' => 'new', 'assigned_to' => $agent->id])->assertSessionHasNoErrors();

    $inquiry->refresh();
    expect($inquiry->assigned_to)->toBe($agent->id)
        ->and($inquiry->assigned_by)->toBe($leader->id)
        ->and($inquiry->status)->toBe(InquiryStatus::InProgress)
        ->and($agent->notifications()->count())->toBe(1)
        ->and($agent->notifications()->first()->data['kind'])->toBe(PortalNotification::INQUIRY_ASSIGNED);
    $this->assertDatabaseHas('audit_logs', ['event' => 'assigned', 'auditable_id' => $inquiry->id]);
})->group('FUP-03');

test('a team leader cannot assign outside their team and an agent cannot reassign', function () {
    $leader = actingAsRole('team-leader');
    $inquiry = Inquiry::query()->create(['name' => 'Free Lead', 'status' => 'new']);

    $this->put(route('sales.inquiries.update', $inquiry->id), ['status' => 'new', 'assigned_to' => userWithRole('agent')->id])->assertSessionHasErrors('assigned_to');

    $agent = actingAsRole('agent');
    $mine = Inquiry::query()->create(['name' => 'Mine', 'status' => 'new', 'assigned_to' => $agent->id]);
    $this->put(route('sales.inquiries.update', $mine->id), ['status' => 'in_progress', 'assigned_to' => userWithRole('agent')->id])->assertSessionHasErrors('assigned_to');

    // The agent can still move the status of their own inquiry.
    $this->put(route('sales.inquiries.update', $mine->id), ['status' => 'closed'])->assertSessionHasNoErrors();
    expect($mine->fresh()->status)->toBe(InquiryStatus::Closed)->and($mine->fresh()->assigned_to)->toBe($agent->id);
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
    $inquiry = Inquiry::query()->create(['name' => 'Lead', 'status' => 'new', 'assigned_to' => $agent->id]);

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
