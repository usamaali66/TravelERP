<?php

namespace Database\Factories;

use App\Enums\BookingStage;
use App\Enums\PaymentType;
use App\Enums\StopoverType;
use App\Models\Airline;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Invoice\InvoiceNumberGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * A plain GBP booking: one passenger, fare 400, supplier cost 300, nothing received yet.
 * Invoice numbers come from the real generator so tests never collide.
 *
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'customer_id' => fn () => Customer::query()->create(['name' => $name, 'phone' => fake()->unique()->e164PhoneNumber(), 'email' => fake()->unique()->safeEmail()])->id,
            'created_by' => fn () => User::factory(),
            'supplier_id' => fn () => Supplier::query()->firstOrCreate(['name' => 'Factory Supplier'], ['billing_currency' => 'GBP'])->id,
            'airline_id' => fn () => Airline::query()->firstOrCreate(['code' => 'FA'], ['name' => 'Factory Air'])->id,
            'title' => 'mr',
            'customer_name' => $name,
            'phone' => fake()->e164PhoneNumber(),
            'email' => fake()->safeEmail(),
            'departure_airport' => 'LHR',
            'destination' => fake()->randomElement(['ISB', 'LHE', 'DXB', 'JFK', 'KHI']),
            'departure_date' => now()->addDays(20)->toDateString(),
            'return_date' => null,
            'flight_type' => 'one_way',
            'booking_class' => 'economy',
            'stopover_type' => StopoverType::Direct,
            'pnr' => strtoupper(fake()->bothify('??####')),
            'passengers_count' => 1,
            'airline_segments' => 'FA 101 LHR-ISB',
            'supplier_cost_amount' => '300.00',
            'supplier_cost_currency' => 'GBP',
            'exchange_rate_used' => '1',
            'supplier_cost_gbp' => '300.00',
            'sale_price' => '400.00',
            'card_charges_total' => '0.00',
            'profit' => '100.00',
            'payment_method' => 'bank_transfer',
            'payment_type' => PaymentType::Partial,
            'due_date' => now()->addDays(10)->toDateString(),
            'received_total' => '0.00',
            'remaining' => '400.00',
            'stage' => BookingStage::Booking,
        ];
    }

    public function configure(): static
    {
        return $this
            ->afterMaking(function (Booking $booking): void {
                if ($booking->getAttribute('invoice_seq') === null) {
                    $invoice = DB::transaction(fn () => app(InvoiceNumberGenerator::class)->nextInvoice());
                    $booking->invoice_seq = $invoice['seq'];
                    $booking->invoice_no = $booking->invoice_no ?: $invoice['number'];
                }
            })
            ->afterCreating(function (Booking $booking): void {
                if ($booking->passengers()->doesntExist()) {
                    BookingPassenger::query()->create([
                        'booking_id' => $booking->id, 'position' => 1, 'title' => 'mr', 'first_name' => 'Test', 'surname' => 'Passenger',
                        'date_of_birth' => '1990-01-01', 'fare' => $booking->sale_price, 'admin_fees' => 0, 'additional_taxes' => 0,
                        'card_charges_deduction' => 0, 'payment_received_from_card' => 0,
                    ]);
                }
            });
    }

    public function ownedBy(User $user): static
    {
        return $this->state(fn (): array => ['created_by' => $user->id]);
    }

    public function stage(BookingStage $stage): static
    {
        return $this->state(fn (): array => ['stage' => $stage]);
    }

    public function departingInDays(int $days): static
    {
        return $this->state(fn (): array => ['departure_date' => company_today()->addDays($days)->toDateString()]);
    }
}
