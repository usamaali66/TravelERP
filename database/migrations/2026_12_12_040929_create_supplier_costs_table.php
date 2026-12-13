<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ticket costs typed by hand for a consolidator (they are paid every week). A cost is unpaid until a supplier payment covers it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('cost_date');
            $table->string('ticket_ref', 120);
            $table->string('description', 500)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('GBP');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->decimal('amount_gbp', 14, 2);
            $table->foreignId('supplier_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['supplier_id', 'cost_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_costs');
    }
};
