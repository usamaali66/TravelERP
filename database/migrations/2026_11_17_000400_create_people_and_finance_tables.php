<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('check_in');
            $table->time('check_out')->nullable();
            $table->boolean('is_late')->default(false);
            $table->boolean('left_early')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'date']);
            $table->index('date');
        });

        Schema::create('leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('reason', 500)->nullable();
            $table->string('status', 20)->default('approved');
            $table->unsignedSmallInteger('days_total')->default(0);
            $table->unsignedSmallInteger('planned_days')->default(0);
            $table->unsignedSmallInteger('emergency_days')->default(0);
            $table->unsignedSmallInteger('unpaid_days')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'from_date', 'to_date']);
            $table->index('status');
        });

        Schema::create('leave_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->boolean('is_paid')->default(true);
            $table->string('bucket', 20)->nullable();
            $table->index('date');
        });

        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('planned_total')->default(0);
            $table->unsignedSmallInteger('planned_used')->default(0);
            $table->unsignedSmallInteger('emergency_total')->default(0);
            $table->unsignedSmallInteger('emergency_used')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'year']);
        });

        Schema::create('holiday_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('total_days', 6, 2)->default(0);
            $table->decimal('remaining_days', 6, 2)->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'year']);
        });

        Schema::create('restriction_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->decimal('default_amount', 14, 2)->default(0);
            $table->string('currency', 3)->default('PKR');
            $table->string('applies_to', 20)->default('agent');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('basic_salary', 14, 2);
            $table->unsignedSmallInteger('working_days');
            $table->decimal('daily_rate', 14, 2);
            $table->decimal('total_profit_gbp', 14, 2)->default(0);
            $table->boolean('bonus_threshold_reached')->default(false);
            $table->decimal('total_in', 14, 2);
            $table->decimal('total_out', 14, 2);
            $table->decimal('net_pkr', 14, 2);
            $table->decimal('net_gbp', 14, 2)->nullable();
            $table->decimal('pkr_rate_used', 18, 8)->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'year', 'month']);
        });

        Schema::create('salary_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 5);
            $table->string('code', 40);
            $table->string('label');
            $table->decimal('amount', 14, 2);
            $table->json('meta')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('holiday_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('holiday_allowance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('days', 6, 2);
            $table->decimal('amount', 14, 2);
            $table->timestamps();
        });

        Schema::create('penalties', function (Blueprint $table) {
            $table->id();
            $table->string('applies_to', 20)->default('agent');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained('restriction_rules')->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('PKR');
            $table->date('penalty_date');
            $table->string('reason', 500)->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('charged_by')->nullable();
            $table->foreignId('taken_in_salary_id')->nullable()->constrained('salaries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'penalty_date']);
            $table->index('status');
        });

        Schema::create('security_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 14, 2)->default(0);
            $table->unsignedInteger('months_deducted')->default(0);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('security_deposit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('security_deposit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('deduction');
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedTinyInteger('month')->nullable();
            $table->decimal('amount', 14, 2);
            $table->boolean('is_cleared')->default(false);
            $table->decimal('cleared_amount', 14, 2)->default(0);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('monthly_repayment', 14, 2);
            $table->decimal('balance_remaining', 14, 2);
            $table->date('given_on');
            $table->string('status', 20)->default('open');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('advance_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('paid_on');
            $table->timestamps();
            $table->unique(['advance_id', 'salary_id']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('paid_on');
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('GBP');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->decimal('amount_gbp', 14, 2);
            $table->string('method', 40)->nullable();
            $table->string('reference')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['supplier_id', 'paid_on']);
        });

        Schema::create('supplier_payment_booking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->unique(['supplier_payment_id', 'booking_id']);
        });

        Schema::create('supplier_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->date('adjusted_on');
            $table->string('kind', 30);
            $table->string('direction', 10);
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('GBP');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->decimal('amount_gbp', 14, 2);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['supplier_id', 'adjusted_on']);
        });
    }

    public function down(): void
    {
        foreach ([
            'supplier_adjustments', 'supplier_payment_booking', 'supplier_payments', 'advance_repayments', 'advances',
            'security_deposit_entries', 'security_deposits', 'penalties', 'holiday_entries', 'salary_lines', 'salaries',
            'restriction_rules', 'holiday_allowances', 'leave_balances', 'leave_days', 'leaves', 'attendances',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
