<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic late-arrival fines (one per late attendance day) and admin relief on any fine.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penalties', function (Blueprint $table) {
            $table->foreignId('attendance_id')->nullable()->unique()->after('booking_id')->constrained('attendances')->nullOnDelete();
            $table->decimal('relief_amount', 14, 2)->default(0)->after('amount');
            $table->string('relief_reason', 500)->nullable()->after('relief_amount');
            $table->foreignId('relieved_by')->nullable()->after('relief_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('relieved_at')->nullable()->after('relieved_by');
        });
    }

    public function down(): void
    {
        Schema::table('penalties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_id');
            $table->dropConstrainedForeignId('relieved_by');
            $table->dropColumn(['relief_amount', 'relief_reason', 'relieved_at']);
        });
    }
};
