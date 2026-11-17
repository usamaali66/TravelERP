<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\ReminderLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A sent Discord reminder three days before departure.
 *
 * @extends Factory<ReminderLog>
 */
class ReminderLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'channel' => ReminderLog::CHANNEL_DISCORD,
            'days_before' => 3,
            'status' => ReminderLog::STATUS_SENT,
            'sent_at' => now(),
        ];
    }
}
