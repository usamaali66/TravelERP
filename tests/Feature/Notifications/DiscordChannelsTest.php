<?php

use App\Enums\DiscordChannel;
use App\Models\Booking;
use App\Notifications\PortalNotification;
use App\Services\Leave\AttendanceService;
use App\Services\Notifications\DiscordAlerts;
use App\Services\Notifications\DiscordNotifier;
use App\Services\Notifications\ReminderService;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
| Every notification is posted to its own Discord channel, each with its own webhook.
*/

beforeEach(function () {
    Http::fake(['discord.test/*' => Http::response(null, 204)]);
    config(['yourflights.discord_webhooks' => collect(DiscordChannel::cases())
        ->mapWithKeys(fn (DiscordChannel $channel) => [$channel->value => 'https://discord.test/api/webhooks/'.$channel->value.'/token'])
        ->all()]);
    app()->forgetInstance(DiscordNotifier::class);
});

/**
 * @return list<string> the messages posted to that channel's webhook
 */
function discordPostsTo(DiscordChannel $channel): array
{
    return Http::recorded()
        ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/webhooks/'.$channel->value.'/'))
        ->map(fn (array $pair) => $pair[0]['content'])
        ->values()
        ->all();
}

test('a bell notification is posted to its channel and mentions the person', function () {
    $agent = userWithRole('agent', ['discord_user' => '987654321']);

    $agent->notify(new PortalNotification(PortalNotification::BOOKING_ASSIGNED, 'File assigned to you', 'YFHL9 · Jane Doe was assigned to you.', 'https://portal.test/b/9'));

    $posts = discordPostsTo(DiscordChannel::SalesTeam);
    expect($posts)->toHaveCount(1)
        ->and($posts[0])->toContain('<@987654321>')->toContain('**File assigned to you**')->toContain('<https://portal.test/b/9>')
        ->and($agent->notifications()->count())->toBe(1);
});

test('the flight reminder bell is not posted twice: the reminder service posts it to #flight-reminders', function () {
    $agent = userWithRole('agent');
    $booking = Booking::factory()->ownedBy($agent)->departingInDays(3)->create();

    app(ReminderService::class)->sendFlightReminders();

    expect(discordPostsTo(DiscordChannel::FlightReminders))->toHaveCount(1)
        ->and(discordPostsTo(DiscordChannel::FlightReminders)[0])->toContain($booking->invoice_no)
        ->and(discordPostsTo(DiscordChannel::SalesTeam))->toBe([]);
});

test('a website lead is posted to #new-leads and can never ping everyone', function () {
    $this->postJson(route('api.public.inquiries.store'), [
        'name' => '@everyone Web Lead', 'email' => 'lead@example.test', 'phone' => '+44 20 0000 0000',
    ], ['X-Inquiry-Key' => 'test-inquiry-key'])->assertCreated();

    expect(discordPostsTo(DiscordChannel::NewLeads))->toHaveCount(1)
        ->and(discordPostsTo(DiscordChannel::NewLeads)[0])->toContain('New lead')->toContain('Web Lead')->toContain('(website)');
    Http::assertSent(fn (Request $request) => $request['allowed_mentions'] === ['parse' => ['users']]);
});

test('a late sign-in is posted to #attendance and its fine to #fines', function () {
    $agent = userWithRole('agent', ['name' => 'Jenny Late', 'shift_start' => '09:00', 'shift_end' => '18:00']);

    app(AttendanceService::class)->checkIn($agent, Carbon::parse('2026-03-10 09:20:00', Settings::attendanceTimezone()));

    expect(discordPostsTo(DiscordChannel::Attendance))->toHaveCount(1)
        ->and(discordPostsTo(DiscordChannel::Attendance)[0])->toContain('Jenny Late checked in **late** at 09:20')
        ->and(discordPostsTo(DiscordChannel::Fines))->toHaveCount(1)
        ->and(discordPostsTo(DiscordChannel::Fines)[0])->toContain('PKR 300')->toContain('Late arrival');
});

test('the daily report lists yesterday\'s files per agent in #daily-sales-report', function () {
    Cache::flush();
    $agent = userWithRole('agent', ['name' => 'Elsa Seller']);
    $this->travelTo(company_today()->subDay()->setTime(12, 0));
    Booking::factory()->ownedBy($agent)->count(2)->create(['sale_price' => '400.00']);
    $this->travelBack();

    $this->artisan('discord:daily-digest')->expectsOutputToContain('sent')->assertSuccessful();

    expect(discordPostsTo(DiscordChannel::DailySalesReport))->toHaveCount(1)
        ->and(discordPostsTo(DiscordChannel::DailySalesReport)[0])->toContain('daily sales report')->toContain('Elsa Seller: 2 files · GBP 800.00');
});

test('a channel without a webhook posts nothing and nothing fails', function () {
    config(['yourflights.discord_webhooks.sales_team' => null]);
    app()->forgetInstance(DiscordNotifier::class);

    userWithRole('agent')->notify(new PortalNotification(PortalNotification::DUE_PAYMENT, 'Payment due', 'Call YFHL1 and collect GBP 5.00'));

    Http::assertNothingSent();
});

test('demo data is never announced', function () {
    DiscordAlerts::muted(fn () => app(DiscordAlerts::class)->post(DiscordChannel::SalesTeam, 'demo'));

    Http::assertNothingSent();
});

test('signing in posts attendance, late mark and fine at once, without a queue worker or cron', function () {
    config(['queue.default' => 'database']);
    $agent = userWithRole('agent', ['name' => 'Jenny Panel', 'shift_start' => '09:00', 'shift_end' => '18:00']);
    $this->travelTo(Carbon::parse('2026-03-10 09:20:00', Settings::attendanceTimezone()));

    $this->post(route('login'), ['email' => $agent->email, 'password' => 'password-for-tests'])->assertRedirect(route('dashboard'));

    expect(discordPostsTo(DiscordChannel::Attendance))->toHaveCount(1)
        ->and(discordPostsTo(DiscordChannel::Attendance)[0])->toContain('Jenny Panel checked in **late** at 09:20')
        ->and(discordPostsTo(DiscordChannel::Fines))->toHaveCount(1)
        ->and(discordPostsTo(DiscordChannel::Fines)[0])->toContain('Late arrival')
        ->and(DB::table('jobs')->count())->toBe(0);
});

test('a message Discord refuses is kept in the queue to be tried again', function () {
    config(['queue.default' => 'database', 'yourflights.discord_webhooks.fines' => 'https://refused.test/hook']);
    Http::fake(['refused.test/*' => Http::response(null, 429)]);
    app()->forgetInstance(DiscordNotifier::class);

    app(DiscordAlerts::class)->post(DiscordChannel::Fines, 'busy');

    expect(DB::table('jobs')->count())->toBe(1);
});
