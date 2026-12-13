<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each bank account holds: its opening balance plus every statement line, including withdrawals typed by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->decimal('opening_balance', 14, 2)->default(0)->after('last4');
        });

        Schema::table('bank_statement_lines', function (Blueprint $table) {
            $table->boolean('is_withdrawal')->default(false)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $table) {
            $table->dropColumn('is_withdrawal');
        });

        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropColumn('opening_balance');
        });
    }
};
