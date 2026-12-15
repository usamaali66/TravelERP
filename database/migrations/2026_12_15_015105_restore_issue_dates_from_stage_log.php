<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every stage move used to stamp issued_at with the current time, so clearing a file moved its profit into the month
 * it was cleared. The stage log still knows when each file was issued: put that date back. Files with no such log
 * entry (brought over from the old portal) keep the date they have. A file that is back in Booking has no issue date.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('bookings')->where('stage', 'booking')->whereNotNull('issued_at')->update(['issued_at' => null]);

        DB::table('bookings')->whereIn('stage', ['issued', 'clear'])->orderBy('id')->chunkById(200, function ($bookings): void {
            $issued = DB::table('booking_stage_logs')
                ->whereIn('booking_id', $bookings->pluck('id'))
                ->where('from_stage', 'booking')
                ->where('to_stage', 'issued')
                ->groupBy('booking_id')
                ->selectRaw('booking_id, max(created_at) as issued_on')
                ->pluck('issued_on', 'booking_id');

            foreach ($issued as $bookingId => $date) {
                DB::table('bookings')->where('id', $bookingId)->update(['issued_at' => $date]);
            }
        });
    }

    public function down(): void
    {
        // The dates that were overwritten were wrong; there is nothing to put back.
    }
};
