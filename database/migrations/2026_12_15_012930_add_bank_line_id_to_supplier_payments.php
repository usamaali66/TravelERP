<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A supplier paid straight from a company bank account carries the statement line that took the money out,
 * so the bank balance and the supplier ledger stay the same payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->foreignId('bank_line_id')->nullable()->after('supplier_id')->constrained('bank_statement_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bank_line_id');
        });
    }
};
