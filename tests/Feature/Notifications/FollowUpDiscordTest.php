<?php

use App\Enums\DiscordChannel;
use App\Models\Booking;
use App\Models\FollowUp;
use App\Services\Notifications\DiscordNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/*
| The #follow-ups channel: a message when a call is scheduled or moved, and another when its time arrives.
*/

beforeEach(function () {
    Http::fake(['discord.test/*' => Http::response(null, 204)]);
    config(['yourflights.discord_webhooks' => collect(DiscordChannel::cases())
        ->mapWithKeys(fn (DiscordChannel $channel) => [$channel->value => 'https://discord.test/api/webhooks/'.$channel->value.'/token'])
        ->all()]);
    app()->forgetInstance(DiscordNotifier::class);
});

/**
 * @return list<string>
 */
function followUpPosts(): array
{
    return Http::recorded()
        ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/webhooks/follow_ups/'))
        ->map(fn (array $pair) => $pair[0]['content'])
        ->values()
        ->all();
}

test('scheduling a call posts the customer, number, agent, date and time, and again when the time arrives', function () {
    $this->travelTo(Carbon::parse('2026-03-10 09:00:00', company_tz()));
    $agent = actingAsRole('agent', ['name' => 'Sam Caller', 'discord_user' => '12345']);
    $booking = Booking::factory()->ownedBy($agent)->create(['customer_name' => 'Jane Customer', 'phone' => '07000 123456']);

    $this->post(route('sales.followups.store'), [
        'booking_id' => $booking->id, 'type' => 'payment_call', 'assigned_to' => $agent->id, 'scheduled_at' => '2026-03-10T14:30',
    ])->assertRedirect();

    expect(followUpPosts())->toHaveCount(1)
        ->and(followUpPosts()[0])->toContain('Follow-up scheduled')->toContain('Passenger: Jane Customer')->toContain('Contact number: 07000 123456')
        ->toContain('Agent: Sam Caller <@12345>')->toContain('Follow-up date: 10 Mar 2026')->toContain('Callback time: 14:30');

    $this->artisan('followups:remind')->expectsOutputToContain('nothing to do')->assertSuccessful();

    $this->travelTo(Carbon::parse('2026-03-10 14:30:20', company_tz()));
    app()->instance('request', Request::create('/')); // the scheduler runs outside any page, so it posts at once
    $this->artisan('followups:remind')->expectsOutputToContain('1 reminder(s)')->assertSuccessful();
    $this->artisan('followups:remind')->expectsOutputToContain('nothing to do')->assertSuccessful();

    expect(followUpPosts())->toHaveCount(2)
        ->and(followUpPosts()[1])->toContain('<@12345> **please call now**')->toContain('Jane Customer')->toContain('Callback time: 14:30');
})->group('FUP-13');

test('moving a call posts the new time and reminds again, while a completed or old call is never announced', function () {
    $this->travelTo(Carbon::parse('2026-03-10 09:00:00', company_tz()));
    $agent = actingAsRole('agent');
    $call = FollowUp::factory()->create(['assigned_to' => $agent->id, 'scheduled_at' => now()->subHour(), 'reminded_at' => now()]);

    $this->put(route('sales.followups.update', $call->id), ['type' => $call->type->value, 'assigned_to' => $agent->id, 'scheduled_at' => '2026-03-10T11:00'])->assertRedirect();
    expect(followUpPosts())->toHaveCount(1)->and(followUpPosts()[0])->toContain('Follow-up changed')->toContain('Callback time: 11:00')
        ->and($call->refresh()->reminded_at)->toBeNull();

    FollowUp::factory()->create(['assigned_to' => $agent->id, 'scheduled_at' => now()->subDays(3)]);
    FollowUp::factory()->create(['assigned_to' => $agent->id, 'scheduled_at' => now()->subMinute(), 'completed_at' => now(), 'completed_by' => $agent->id]);
    $this->travelTo(Carbon::parse('2026-03-10 11:00:30', company_tz()));
    app()->instance('request', Request::create('/'));
    $this->artisan('followups:remind')->expectsOutputToContain('1 reminder(s)')->assertSuccessful();
})->group('FUP-13');

test('management can view one agent\'s follow-ups, with the counts and tags keeping that agent', function () {
    actingAsRole('creator');
    [$first, $second] = [userWithRole('agent'), userWithRole('agent')];
    foreach ([[$first, 'Customer Of First'], [$second, 'Customer Of Second']] as [$agent, $name]) {
        $booking = Booking::factory()->ownedBy($agent)->create(['customer_name' => $name]);
        FollowUp::factory()->create(['assigned_to' => $agent->id, 'booking_id' => $booking->id, 'inquiry_id' => null, 'scheduled_at' => now()->addDay()]);
    }

    $response = $this->get(route('sales.followups.index', ['agent' => $second->id]))->assertOk()->assertSee('All agents')
        ->assertSee(route('sales.followups.index', ['agent' => $second->id, 'status' => 'yellow']));

    expect($response->viewData('rows')->pluck('assigned_to')->all())->toBe([$second->id])
        ->and($response->viewData('counts')['yellow'])->toBe(1);
})->group('FUP-14');
