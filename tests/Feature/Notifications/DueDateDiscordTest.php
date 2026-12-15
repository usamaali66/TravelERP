<?php

use App\Enums\DiscordChannel;
use App\Models\Airline;
use App\Models\Booking;
use App\Models\Supplier;
use App\Services\Notifications\DiscordNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/*
| The #due-date channel: when a due date is set, on the day, and daily while it stays unpaid.
*/

beforeEach(function () {
    Cache::flush();
    Http::fake(['discord.test/*' => Http::response(null, 204)]);
    config(['yourflights.discord_webhooks' => collect(DiscordChannel::cases())
        ->mapWithKeys(fn (DiscordChannel $channel) => [$channel->value => 'https://discord.test/api/webhooks/'.$channel->value.'/token'])
        ->all()]);
    app()->forgetInstance(DiscordNotifier::class);
});

/**
 * @return list<string>
 */
function dueDatePosts(): array
{
    return Http::recorded()
        ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/webhooks/due_date/'))
        ->map(fn (array $pair) => $pair[0]['content'])
        ->values()
        ->all();
}

function partPaidBooking(array $attributes): Booking
{
    return Booking::factory()->create([
        'sale_price' => '900.00', 'received_total' => '500.00', 'remaining' => '400.00', 'phone' => '07000 222333', 'pnr' => 'PNR777', ...$attributes,
    ]);
}

test('a booking saved with a due date is announced with the passenger, number, reference, amount and agent', function () {
    $agent = actingAsRole('agent', ['name' => 'Dana Agent', 'discord_user' => '555']);
    $due = company_today()->addDays(5);

    $this->post(route('sales.bookings.store'), [
        'supplier_id' => Supplier::factory()->create()->id, 'airline_id' => Airline::factory()->create()->id,
        'title' => 'mr', 'customer_name' => 'Omar Passenger', 'phone' => '07000 999888', 'email' => 'omar@example.test', 'post_code' => 'E1 6AN',
        'departure_airport' => 'LHR', 'destination' => 'LHE', 'departure_date' => company_today()->addDays(30)->toDateString(),
        'flight_type' => 'one_way', 'pnr' => 'ZZTOP1', 'booking_class' => 'economy', 'stopover_type' => 'direct', 'passengers_count' => 1,
        'passengers' => [['title' => 'mr', 'first_name' => 'Omar', 'surname' => 'Passenger', 'date_of_birth' => '1990-01-01', 'fare' => '500']],
        'supplier_cost_amount' => '400', 'supplier_cost_currency' => 'GBP', 'payment_method' => 'bank_transfer', 'payment_source' => 'bank_transfer',
        'payment_type' => 'partial', 'received_now' => '100', 'due_date' => $due->toDateString(),
    ])->assertSessionHasNoErrors();

    $booking = Booking::query()->latest('id')->firstOrFail();
    expect(dueDatePosts())->toHaveCount(1)
        ->and(dueDatePosts()[0])->toContain('Due date set')->toContain('Passenger: Omar Passenger')->toContain('Contact number: 07000 999888')
        ->toContain('Booking reference: '.$booking->invoice_no.' · PNR ZZTOP1')->toContain('Outstanding: GBP 400.00')
        ->toContain('Due date: '.fmt_date($due))->toContain('Agent: Dana Agent <@555>');
})->group('REM-10');

test('on the due date the agent is reminded once, and a paid booking is never chased', function () {
    $this->travelTo(Carbon::parse('2026-03-10 08:59:00', company_tz()));
    $agent = userWithRole('agent', ['discord_user' => '555']);
    partPaidBooking(['created_by' => $agent->id, 'customer_name' => 'Owes Today', 'due_date' => '2026-03-10']);
    partPaidBooking(['customer_name' => 'Paid Up', 'due_date' => '2026-03-10', 'received_total' => '900.00', 'remaining' => '0.00']);
    partPaidBooking(['customer_name' => 'Owes Later', 'due_date' => '2026-03-20']);

    $this->artisan('duedates:remind')->expectsOutputToContain('nothing to do')->assertSuccessful();

    $this->travelTo(Carbon::parse('2026-03-10 09:05:00', company_tz()));
    $this->artisan('duedates:remind')->expectsOutputToContain('1 due today')->assertSuccessful();
    $this->artisan('duedates:remind')->expectsOutputToContain('nothing to do')->assertSuccessful();

    expect(dueDatePosts())->toHaveCount(1)
        ->and(dueDatePosts()[0])->toContain('<@555> **collect this payment today**')->toContain('Owes Today')->toContain('Outstanding: GBP 400.00')
        ->not->toContain('Paid Up');
})->group('REM-10');

test('unpaid balances stay listed as overdue once a day until they are paid', function () {
    $this->travelTo(Carbon::parse('2026-03-10 10:00:00', company_tz()));
    $late = partPaidBooking(['customer_name' => 'Very Late', 'due_date' => '2026-03-07']);

    $this->artisan('duedates:remind')->expectsOutputToContain('1 overdue listed')->assertSuccessful();
    $this->artisan('duedates:remind')->expectsOutputToContain('nothing to do')->assertSuccessful();
    expect(dueDatePosts())->toHaveCount(1)
        ->and(dueDatePosts()[0])->toContain('Overdue payments: 1')->toContain('Very Late')->toContain('3 days late')->toContain($late->invoice_no);

    $this->travelTo(Carbon::parse('2026-03-11 10:00:00', company_tz()));
    $this->artisan('duedates:remind')->expectsOutputToContain('1 overdue listed')->assertSuccessful();

    $late->forceFill(['received_total' => '900.00', 'remaining' => '0.00'])->saveQuietly();
    $this->travelTo(Carbon::parse('2026-03-12 10:00:00', company_tz()));
    $this->artisan('duedates:remind')->expectsOutputToContain('nothing to do')->assertSuccessful();
    expect(dueDatePosts())->toHaveCount(2);
})->group('REM-10');
