<?php

namespace Database\Factories;

use App\Enums\DraftStatus;
use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\DraftType;
use App\Services\Invoice\InvoiceNumberGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A draft on a booking with its own never-reused number.
 *
 * @extends Factory<BookingDraft>
 */
class BookingDraftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'draft_no' => fn () => app(InvoiceNumberGenerator::class)->nextDraft(),
            'booking_id' => Booking::factory(),
            'draft_type_id' => fn () => DraftType::query()->orderBy('id')->value('id') ?? DraftType::factory(),
            'status' => DraftStatus::Draft,
            'data' => ['notes' => fake()->sentence()],
        ];
    }
}
