<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bookings imported from the old portal kept their baggage as a "Baggage: 2 pieces" line in the airline segments.
 * Copy it into the baggage field, which is what the invoice prints. A baggage typed here is never overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('bookings')
            ->where(fn ($query) => $query->whereNull('baggage')->orWhere('baggage', ''))
            ->where('airline_segments', 'like', '%Baggage: %')
            ->orderBy('id')
            ->select(['id', 'airline_segments'])
            ->chunkById(200, function ($bookings): void {
                foreach ($bookings as $booking) {
                    if (preg_match('/^Baggage: (\d+ pieces?)\r?$/m', (string) $booking->airline_segments, $found)) {
                        DB::table('bookings')->where('id', $booking->id)->update(['baggage' => $found[1]]);
                    }
                }
            });
    }

    public function down(): void
    {
        // The filled values cannot be told apart from typed ones, so they are kept.
    }
};
