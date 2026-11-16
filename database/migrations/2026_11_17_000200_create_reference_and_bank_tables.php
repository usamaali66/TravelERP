<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3)->unique();
            $table->string('name');
            $table->string('symbol', 8)->nullable();
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('currency_code', 3);
            $table->decimal('rate_to_gbp', 18, 8);
            $table->date('effective_date');
            $table->string('note')->nullable();
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['currency_code', 'effective_date', 'id']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('title', 20)->nullable();
            $table->string('name');
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('post_code', 20)->nullable();
            $table->string('phone_normalized', 40)->nullable();
            $table->string('email_normalized')->nullable();
            $table->timestamps();
            $table->index('name');
            $table->index('phone_normalized');
            $table->index('email_normalized');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('billing_currency', 3)->default('GBP');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('airlines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->string('via_note')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_counters', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('bank')->nullable();
            $table->string('currency', 3)->default('GBP');
            $table->string('last4', 4)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_statement_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained()->cascadeOnDelete();
            $table->string('original_name');
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_imported')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('import_id')->nullable()->constrained('bank_statement_imports')->cascadeOnDelete();
            $table->date('line_date');
            $table->string('description', 500)->nullable();
            $table->string('reference')->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('status', 20)->default('unmatched');
            $table->string('dispute_note', 500)->nullable();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->index(['bank_account_id', 'line_date']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statement_imports');
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('invoice_counters');
        Schema::dropIfExists('airlines');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('currencies');
    }
};
