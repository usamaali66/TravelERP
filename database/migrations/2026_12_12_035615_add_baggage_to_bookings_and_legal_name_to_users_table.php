<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Baggage allowance printed on the customer's invoice, and the original (legal) name printed on salary slips:
 * agents work under a sales name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('baggage', 120)->nullable()->after('vendor_locator');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('legal_name', 150)->nullable()->after('name');
        });

        // The company e-mail is printed on every document; fill it only where it was never set.
        DB::table('settings')->where('key', 'company_email')
            ->where(fn ($query) => $query->whereNull('value')->orWhere('value', ''))
            ->update(['value' => config('yourflights.settings.company_email')[0]]);
        Settings::flush();
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('baggage'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('legal_name'));
    }
};
