<?php

use App\Enums\BookingStage;
use App\Enums\PaymentType;
use App\Mail\AgentFlightReminderMail;
use App\Mail\FlightReminderMail;
use App\Models\AgentTarget;
use App\Models\Booking;
use App\Models\ReminderLog;
use App\Notifications\PortalNotification;
use App\Services\Notifications\DiscordNotifier;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
| Scheduled jobs (19.2) and notifications (19.1). Every command is safe to run twice.
*/

beforeEach(fn () => Mail::fake());

test('flights:remind sends on the reminder days only and never twice', function () {
    $agent = userWithRole('agent');
    $in3 = Booking::factory()->ownedBy($agent)->departingInDays(3)->create();
    $in1 = Booking::factory()->ownedBy($agent)->departingInDays(1)->create();
    $in2 = Booking::factory()->ownedBy($agent)->departingInDays(2)->create();
    Booking::factory()->ownedBy($agent)->departingInDays(1)->stage(BookingStage::Clear)->create();

    $this->artisan('flights:remind')->assertSuccessful();
    $this->artisan('flights:remind')->expectsOutputToContain('nothing to send')->assertSuccessful();

    // Days 3 and 1 (setting reminder_send_days = 3,1), three channels each (Discord, agent e-mail, client e-mail).
    expect(ReminderLog::query()->count())->toBe(6)
        ->and(ReminderLog::query()->where('booking_id', $in2->id)->exists())->toBeFalse()
        ->and(ReminderLog::query()->where(['booking_id' => $in3->id, 'days_before' => 3])->count())->toBe(3)
        ->and(ReminderLog::query()->where(['booking_id' => $in1->id, 'days_before' => 1])->count())->toBe(3);

    Mail::assertQueued(FlightReminderMail::class, 2);
    expect($agent->notifications()->where('data', 'like', '%flight_reminder%')->count())->toBe(2);
})->group('REM-03', 'REM-04');

test('the reminder is e-mailed to the agent of the file and to the customer', function () {
    $agent = userWithRole('agent', ['email' => 'agent@example.test']);
    $booking = Booking::factory()->ownedBy($agent)->departingInDays(3)->create(['email' => 'customer@example.test']);
    $left = Booking::factory()->ownedBy(userWithRole('agent', ['is_active' => false]))->departingInDays(3)->create();

    $this->artisan('flights:remind')->assertSuccessful();

    Mail::assertQueued(AgentFlightReminderMail::class, fn ($mail) => $mail->hasTo('agent@example.test') && str_contains($mail->render(), $booking->phone));
    Mail::assertQueued(FlightReminderMail::class, fn ($mail) => $mail->hasTo('customer@example.test'));
    Mail::assertQueued(AgentFlightReminderMail::class, 1);
    expect(ReminderLog::query()->where(['booking_id' => $left->id, 'channel' => 'agent_email'])->value('status'))->toBe('skipped');
})->group('REM-05');

test('without a discord webhook the discord reminder is skipped, never an error', function () {
    $booking = Booking::factory()->departingInDays(3)->create();

    $this->artisan('flights:remind')->assertSuccessful();

    $log = ReminderLog::query()->where(['booking_id' => $booking->id, 'channel' => 'discord'])->firstOrFail();
    expect($log->status)->toBe('skipped')
        ->and($log->error)->toBe('Discord webhook not configured')
        ->and(ReminderLog::query()->where(['booking_id' => $booking->id, 'channel' => 'email'])->value('status'))->toBe('sent');
})->group('REM-03');

test('with a discord webhook the agent is mentioned in the message', function () {
    Http::fake(['discord.test/*' => Http::response(null, 204)]);
    config(['yourflights.discord_webhook_url' => 'https://discord.test/api/webhooks/1/abc']);
    app()->forgetInstance(DiscordNotifier::class);
    $agent = userWithRole('agent', ['discord_user' => '123456789']);
    $booking = Booking::factory()->ownedBy($agent)->departingInDays(1)->create();

    $this->artisan('flights:remind')->assertSuccessful();

    expect(ReminderLog::query()->where(['booking_id' => $booking->id, 'channel' => 'discord'])->value('status'))->toBe('sent');
    Http::assertSent(fn ($request) => str_contains($request['content'], '<@123456789>') && str_contains($request['content'], $booking->invoice_no));
})->group('REM-03');

test('changing reminder_send_days changes who is reminded', function () {
    Settings::set('reminder_send_days', '2');
    $booking = Booking::factory()->departingInDays(2)->create();

    $this->artisan('flights:remind')->assertSuccessful();

    expect(ReminderLog::query()->where('booking_id', $booking->id)->count())->toBe(3);
})->group('REM-04', 'SET-01');

test('payments:due-alerts creates one alert per overdue booking per day until paid', function () {
    $agent = userWithRole('agent');
    $overdue = Booking::factory()->ownedBy($agent)->create(['payment_type' => PaymentType::Partial, 'remaining' => '500.00', 'due_date' => company_today()->subDay()->toDateString()]);
    Booking::factory()->ownedBy($agent)->create(['payment_type' => PaymentType::Partial, 'remaining' => '0.00', 'due_date' => company_today()->subDay()->toDateString()]);
    Booking::factory()->ownedBy($agent)->create(['payment_type' => PaymentType::Partial, 'remaining' => '100.00', 'due_date' => company_today()->addDays(5)->toDateString()]);

    $this->artisan('payments:due-alerts')->expectsOutputToContain('1 alert(s)')->assertSuccessful();
    $this->artisan('payments:due-alerts')->expectsOutputToContain('nothing to do')->assertSuccessful();

    $alert = $agent->notifications()->firstOrFail();
    expect($alert->data['message'])->toBe('Call '.$overdue->invoice_no.' and collect GBP 500.00');

    $this->travel(1)->days();
    $this->artisan('payments:due-alerts')->expectsOutputToContain('1 alert(s)')->assertSuccessful();
    expect($agent->notifications()->count())->toBe(2);
})->group('REM-02');

test('the overdue booking is highlighted in the list', function () {
    $agent = actingAsRole('agent');
    Booking::factory()->ownedBy($agent)->create(['payment_type' => PaymentType::Partial, 'remaining' => '500.00', 'due_date' => company_today()->toDateString()]);

    $this->get(route('sales.bookings.index'))->assertOk()->assertSee('row-overdue', false)->assertSee('text-danger">Overdue</small>', false);
})->group('REM-02');

test('discord:daily-digest runs once a day and falls back to the log', function () {
    Cache::flush();

    $this->artisan('discord:daily-digest')->expectsOutputToContain('skipped')->assertSuccessful();
    $this->artisan('discord:daily-digest')->expectsOutputToContain('already sent today')->assertSuccessful();
})->group('REM-03');

test('targets:check notifies once per month when the alert percent is reached', function () {
    $agent = userWithRole('agent');
    AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => company_today()->startOfMonth()->toDateString(), 'target_profit_gbp' => '100.00']);
    Booking::factory()->ownedBy($agent)->stage(BookingStage::Issued)->create(['profit' => '85.00', 'issued_at' => now()]);

    $this->artisan('targets:check')->expectsOutputToContain('1 agent(s) notified')->assertSuccessful();
    $this->artisan('targets:check')->expectsOutputToContain('nothing to do')->assertSuccessful();

    expect($agent->notifications()->first()->data['kind'])->toBe(PortalNotification::TARGET_APPROACHING);
})->group('TGT-03');

test('every scheduled command runs twice in a row cleanly', function (string $command) {
    $this->artisan($command)->assertSuccessful();
    $this->artisan($command)->assertSuccessful();
})->with(['flights:remind', 'discord:daily-digest', 'payments:due-alerts', 'followups:flag-overdue', 'targets:check', 'documents:purge', 'leave:rollover'])->group('SCH-01');

test('leave:rollover creates next year balances once', function () {
    $user = userWithRole('agent');

    $this->artisan('leave:rollover', ['--year' => 2031])->assertSuccessful();
    $this->artisan('leave:rollover', ['--year' => 2031])->expectsOutputToContain('nothing to do')->assertSuccessful();

    $this->assertDatabaseHas('leave_balances', ['user_id' => $user->id, 'year' => 2031, 'planned_total' => 6]);
    $this->assertDatabaseHas('holiday_allowances', ['user_id' => $user->id, 'year' => 2031]);
})->group('LVE-06');

test('notifications: bell feed, open marks read, users only see their own', function () {
    $user = actingAsRole('agent');
    $user->notify(new PortalNotification(PortalNotification::DUE_PAYMENT, 'Payment due', 'Call YFHL1', route('dashboard')));
    $other = userWithRole('agent');
    $other->notify(new PortalNotification(PortalNotification::DUE_PAYMENT, 'Other', 'Not yours', route('dashboard')));

    $this->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1);
    $this->get(route('notifications.index'))->assertOk()->assertSee('Call YFHL1')->assertDontSee('Not yours');

    $mine = $user->notifications()->firstOrFail();
    $this->get(route('notifications.open', $mine->id))->assertRedirect(route('dashboard'));
    expect($mine->fresh()->read_at)->not->toBeNull();

    $this->get(route('notifications.open', $other->notifications()->first()->id))->assertNotFound();
})->group('NAV-02');
