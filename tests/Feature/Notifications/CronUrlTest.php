<?php

use App\Enums\DiscordChannel;
use App\Jobs\PostToDiscord;
use App\Models\Booking;
use App\Models\ReminderLog;
use App\Services\Notifications\DiscordNotifier;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
| Cron by URL: GET /api/cron/run?key=CRON_KEY every minute runs what is due, then sends the queue.
*/

beforeEach(function () {
    Mail::fake();
    Http::fake(['discord.test/*' => Http::response(null, 204)]);
    config(['yourflights.discord_webhooks' => collect(DiscordChannel::cases())
        ->mapWithKeys(fn (DiscordChannel $channel) => [$channel->value => 'https://discord.test/api/webhooks/'.$channel->value.'/token'])
        ->all()]);
    app()->forgetInstance(DiscordNotifier::class);
});

test('the cron urls answer 404 without the right key, and when no key is set', function () {
    $this->getJson(route('cron.run'))->assertNotFound();
    $this->getJson(route('cron.run', ['key' => 'wrong']))->assertNotFound();
    $this->getJson(route('cron.daily-report', ['key' => 'wrong']))->assertNotFound();

    config(['yourflights.cron_key' => '']);
    $this->getJson(route('cron.run', ['key' => '']))->assertNotFound();
});

test('cron/run runs the flight reminders at the reminder time from settings, not a minute later', function () {
    Settings::set('reminder_send_days', '3');
    $booking = Booking::factory()->departingInDays(3)->create();

    $this->travelTo(Carbon::parse(company_today()->toDateString().' 09:01:00', Settings::timezone()));
    $this->getJson(route('cron.run', ['key' => 'test-cron-key']))->assertOk()->assertJsonPath('ran', ['followups:remind: followups:remind - nothing to do.']); // the every-minute jobs only
    expect(ReminderLog::query()->where('booking_id', $booking->id)->exists())->toBeFalse();

    $this->travelTo(Carbon::parse(company_today()->toDateString().' 09:00:00', Settings::timezone()));
    $this->getJson(route('cron.run', ['key' => 'test-cron-key']))->assertOk()->assertJsonPath('queue', 'sent');
    expect(ReminderLog::query()->where('booking_id', $booking->id)->count())->toBe(3);
});

test('cron/queue sends the discord posts waiting in the queue', function () {
    config(['queue.default' => 'database']);
    PostToDiscord::dispatch(DiscordChannel::SalesTeam, 'queued hello');
    expect(DB::table('jobs')->count())->toBe(1);

    $this->getJson(route('cron.queue', ['key' => 'test-cron-key']))->assertOk();

    expect(DB::table('jobs')->count())->toBe(0);
    Http::assertSent(fn ($request) => str_contains($request->url(), '/sales_team/') && $request['content'] === 'queued hello');
});

test('a single job can be run now by its own url', function () {
    Cache::flush();

    $this->getJson(route('cron.daily-report', ['key' => 'test-cron-key']))->assertOk()->assertJsonPath('queue', 'skipped');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/daily_sales_report/'));
});
