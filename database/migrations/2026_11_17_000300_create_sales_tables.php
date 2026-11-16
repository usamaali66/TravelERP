<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('message')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('status', 20)->default('new');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('converted_booking_id')->nullable();
            $table->timestamps();
            $table->index('status');
            $table->index('assigned_to');
            $table->index('created_at');
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no')->unique();
            $table->unsignedBigInteger('invoice_seq')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('airline_id')->constrained()->restrictOnDelete();
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('duplicated_from_id')->nullable()->constrained('bookings')->nullOnDelete();

            // Snapshot of the customer at the time of booking.
            $table->string('title', 20);
            $table->string('customer_name');
            $table->string('phone', 40);
            $table->string('email');
            $table->string('post_code', 20)->nullable();

            $table->string('departure_airport');
            $table->string('destination');
            $table->date('departure_date');
            $table->date('return_date')->nullable();
            $table->string('flight_type', 30);
            $table->string('booking_class', 40);
            $table->string('stopover_type', 20)->default('direct');
            $table->string('stopover_detail')->nullable();
            $table->string('pnr');
            $table->string('vendor_locator')->nullable();
            $table->unsignedSmallInteger('passengers_count')->default(1);
            $table->longText('flight_details')->nullable();
            $table->longText('airline_segments')->nullable();

            $table->decimal('supplier_cost_amount', 14, 2)->default(0);
            $table->string('supplier_cost_currency', 3)->default('GBP');
            $table->decimal('exchange_rate_used', 18, 8)->default(1);
            $table->boolean('exchange_rate_overridden')->default(false);
            $table->string('exchange_rate_override_reason')->nullable();
            $table->decimal('supplier_cost_gbp', 14, 2)->default(0);
            $table->decimal('sale_price', 14, 2)->default(0);
            $table->decimal('card_charges_total', 14, 2)->default(0);
            $table->decimal('profit', 14, 2)->default(0);

            $table->string('payment_method', 40)->nullable();
            $table->string('payment_type', 20)->default('partial');
            $table->date('due_date')->nullable();
            $table->decimal('received_total', 14, 2)->default(0);
            $table->decimal('remaining', 14, 2)->default(0);

            $table->string('stage', 20)->default('booking');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('stage');
            $table->index('created_by');
            $table->index('departure_date');
            $table->index('due_date');
            $table->index('supplier_id');
            $table->index('customer_id');
            $table->index('created_at');
        });

        Schema::create('booking_passengers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('title', 20);
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('surname');
            $table->date('date_of_birth');
            $table->decimal('fare', 14, 2)->default(0);
            $table->decimal('admin_fees', 14, 2)->default(0);
            $table->decimal('additional_taxes', 14, 2)->default(0);
            $table->string('eticket_number')->nullable();
            $table->decimal('card_charges_deduction', 14, 2)->default(0);
            $table->decimal('payment_received_from_card', 14, 2)->default(0);
            $table->timestamps();
            $table->index('eticket_number');
        });

        Schema::create('booking_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('GBP');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->decimal('amount_gbp', 14, 2);
            $table->string('method', 40);
            $table->string('source', 40);
            $table->date('paid_at');
            $table->string('reference')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('bank_line_id')->nullable()->constrained('bank_statement_lines')->nullOnDelete();
            $table->timestamps();
            $table->index(['booking_id', 'paid_at']);
            $table->index('source');
            $table->index('method');
        });

        Schema::create('booking_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('booking_stage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('from_stage', 20)->nullable();
            $table->string('to_stage', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->string('category', 40);
            $table->string('driver', 20)->default('local');
            $table->string('path', 500);
            $table->string('resource_type', 20)->default('raw');
            $table->string('original_name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purge_after')->nullable();
            $table->index('category');
            $table->index('purge_after');
        });

        Schema::create('draft_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->json('fields_schema');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('booking_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('draft_no')->unique();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('draft_type_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->json('data')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('status');
            $table->index('created_by');
        });

        Schema::create('reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->unsignedSmallInteger('days_before');
            $table->string('status', 20);
            $table->timestamp('sent_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
            $table->unique(['booking_id', 'channel', 'days_before']);
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 30)->default('inquiry_call');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('scheduled_at');
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('outcome', 40)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->timestamps();
            $table->index(['assigned_to', 'scheduled_at']);
            $table->index('completed_at');
        });

        Schema::create('agent_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->unsignedInteger('target_bookings')->nullable();
            $table->decimal('target_profit_gbp', 14, 2)->nullable();
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_targets');
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('reminder_logs');
        Schema::dropIfExists('booking_drafts');
        Schema::dropIfExists('draft_types');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('booking_stage_logs');
        Schema::dropIfExists('booking_notes');
        Schema::dropIfExists('booking_payments');
        Schema::dropIfExists('booking_passengers');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('inquiries');
    }
};
