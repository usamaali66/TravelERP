<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('label');
            $table->string('group');
            $table->json('switches');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->string('feature_key');
            $table->boolean('can_view')->default(false);
            $table->boolean('can_create')->default(false);
            $table->boolean('can_edit')->default(false);
            $table->boolean('can_update')->default(false);
            $table->boolean('can_delete')->default(false);
            $table->string('scope', 10)->default('own');
            $table->timestamps();
            $table->unique(['role_id', 'feature_key']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('designations', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('password')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reports_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('vehicle')->nullable();
            $table->date('joining_date')->nullable();
            $table->string('id_number')->nullable();
            $table->string('phone')->nullable();
            $table->string('address_current')->nullable();
            $table->string('address_permanent')->nullable();
            $table->string('degrees')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone')->nullable();
            $table->string('discord_user')->nullable();
            $table->string('photo_path')->nullable();
            $table->decimal('basic_salary', 14, 2)->default(0);
            $table->decimal('security_amount', 14, 2)->default(0);
            $table->unsignedSmallInteger('holiday_days')->default(0);
            $table->time('shift_start')->default('09:00:00');
            $table->time('shift_end')->default('18:00:00');
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
            $table->boolean('reduce_motion')->default(false);
            $table->softDeletes();
            $table->index('role_id');
            $table->index('reports_to_id');
            $table->index('is_active');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type', 20)->default('string');
            $table->string('group')->default('General');
            $table->string('label')->nullable();
            $table->timestamps();
        });

        Schema::create('lookup_values', function (Blueprint $table) {
            $table->id();
            $table->string('group');
            $table->string('key');
            $table->string('label');
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['group', 'key']);
            $table->index(['group', 'is_active', 'sort']);
        });

        Schema::create('login_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('device')->nullable();
            $table->timestamp('logged_in_at');
            $table->index(['user_id', 'logged_in_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->useCurrent();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('role_name')->nullable();
            $table->string('event', 40);
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('auditable_label')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('url', 1000)->nullable();
            $table->index(['auditable_type', 'auditable_id']);
            $table->index('booking_id');
            $table->index('user_id');
            $table->index('event');
            $table->index('created_at');
            $table->index('ip_address');
        });

        $this->protectAuditLog();
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('login_histories');
        Schema::dropIfExists('lookup_values');
        Schema::dropIfExists('settings');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('designation_id');
            $table->dropConstrainedForeignId('reports_to_id');
            $table->dropColumn([
                'vehicle', 'joining_date', 'id_number', 'phone', 'address_current', 'address_permanent', 'degrees',
                'emergency_contact_name', 'emergency_contact_phone', 'discord_user', 'photo_path', 'basic_salary',
                'security_amount', 'holiday_days', 'shift_start', 'shift_end', 'last_seen_at', 'is_active',
                'must_change_password', 'reduce_motion', 'deleted_at',
            ]);
        });

        Schema::dropIfExists('designations');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('features');
        Schema::dropIfExists('roles');
    }

    /**
     * The audit trail is immutable: the database itself rejects UPDATE and DELETE.
     */
    private function protectAuditLog(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            foreach (['UPDATE', 'DELETE'] as $action) {
                $name = 'audit_logs_block_'.strtolower($action);
                DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
                DB::unprepared(
                    "CREATE TRIGGER {$name} BEFORE {$action} ON audit_logs FOR EACH ROW ".
                    "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is immutable'"
                );
            }
        }

        if ($driver === 'sqlite') {
            foreach (['UPDATE', 'DELETE'] as $action) {
                $name = 'audit_logs_block_'.strtolower($action);
                DB::unprepared(
                    "CREATE TRIGGER IF NOT EXISTS {$name} BEFORE {$action} ON audit_logs ".
                    "BEGIN SELECT RAISE(ABORT, 'audit_logs is immutable'); END"
                );
            }
        }
    }
};
