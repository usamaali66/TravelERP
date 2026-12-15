<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the "call now" message of a follow-up was posted, so it is posted once.
 * Calls whose time has already passed are marked as done, so nothing old is announced.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_ups', fn (Blueprint $table) => $table->timestamp('reminded_at')->nullable()->after('overdue_notified_at'));

        DB::table('follow_ups')->where('scheduled_at', '<', now())->update(['reminded_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('follow_ups', fn (Blueprint $table) => $table->dropColumn('reminded_at'));
    }
};
