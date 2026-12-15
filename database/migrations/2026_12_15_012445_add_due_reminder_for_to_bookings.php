<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The due date whose "collect today" message was posted, so each date is announced once
 * and a new date is announced again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->date('due_reminder_for')->nullable()->after('due_date'));
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('due_reminder_for'));
    }
};
