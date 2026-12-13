<?php

use App\Services\Access\PermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inquiries can be added by staff (client, route and travel dates) and move through three stages:
 * Intake, Engaged, Converted. Staff who could edit inquiries may now add them too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->date('inquiry_date')->nullable()->after('id')->index();
            $table->string('departure', 120)->nullable()->after('phone');
            $table->string('destination', 120)->nullable()->after('departure');
            $table->date('departure_date')->nullable()->after('destination');
            $table->date('return_date')->nullable()->after('departure_date');
            $table->foreignId('created_by')->nullable()->after('assigned_by')->constrained('users')->nullOnDelete();
        });

        DB::table('inquiries')->where('status', 'new')->update(['status' => 'intake']);
        DB::table('inquiries')->whereIn('status', ['in_progress', 'closed'])->update(['status' => 'engaged']);

        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('status', 20)->default('intake')->change();
        });

        $this->fillFromMessages();
        $this->allowAdding();
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('status', 20)->default('new')->change();
        });

        DB::table('inquiries')->where('status', 'intake')->update(['status' => 'new']);
        DB::table('inquiries')->where('status', 'engaged')->update(['status' => 'in_progress']);

        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropIndex(['inquiry_date']);
            $table->dropColumn(['inquiry_date', 'departure', 'destination', 'departure_date', 'return_date']);
        });
    }

    /**
     * Earlier website inquiries hold their route and dates in the message text:
     * "Flight inquiry: London → Lagos · depart 2026-05-26 · return 2026-06-13 · Direct".
     */
    private function fillFromMessages(): void
    {
        DB::table('inquiries')->orderBy('id')->each(function (object $inquiry): void {
            $values = ['inquiry_date' => Carbon::parse($inquiry->created_at ?? now(), 'UTC')->timezone(company_tz())->toDateString()];
            $message = (string) $inquiry->message;

            if (preg_match('/^Flight inquiry: (.+?) → ([^·]+)/u', $message, $route)) {
                $values['departure'] = mb_substr(trim($route[1]), 0, 120);
                $values['destination'] = mb_substr(trim($route[2]), 0, 120);
            }
            if (preg_match('/· depart (\d{4}-\d{2}-\d{2})/u', $message, $date)) {
                $values['departure_date'] = $date[1];
            }
            if (preg_match('/· return (\d{4}-\d{2}-\d{2})/u', $message, $date)) {
                $values['return_date'] = $date[1];
            }

            DB::table('inquiries')->where('id', $inquiry->id)->update($values);
        });
    }

    private function allowAdding(): void
    {
        $roles = DB::table('role_permissions')->where('feature_key', 'inquiry')->where('can_edit', true)->pluck('role_id');

        DB::table('role_permissions')->where('feature_key', 'inquiry')->whereIn('role_id', $roles)->update(['can_create' => true]);
        DB::table('features')->where('key', 'inquiry')->update(['switches' => json_encode(['view', 'create', 'edit', 'update', 'delete'])]);

        foreach ($roles as $role) {
            app(PermissionService::class)->forget((int) $role);
        }
    }
};
