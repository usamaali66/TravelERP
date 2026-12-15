<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many people want to travel. Inquiries imported from the old portal carry the numbers in their first message
 * ("2 adult(s), 1 child(ren)"), so they are filled from there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', fn (Blueprint $table) => $table->unsignedSmallInteger('passengers_count')->nullable()->after('return_date'));

        DB::table('inquiries')->where('message', 'like', 'Flight inquiry:%')->orderBy('id')->select(['id', 'message'])
            ->chunkById(200, function ($inquiries): void {
                foreach ($inquiries as $inquiry) {
                    preg_match_all('/(\d+) (?:adult\(s\)|child\(ren\)|infant\(s\))/', (string) $inquiry->message, $found);
                    $count = array_sum(array_map(intval(...), $found[1]));
                    if ($count >= 1 && $count <= 99) {
                        DB::table('inquiries')->where('id', $inquiry->id)->update(['passengers_count' => $count]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('inquiries', fn (Blueprint $table) => $table->dropColumn('passengers_count'));
    }
};
