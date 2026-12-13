<?php

use App\Models\Feature;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/*
| Problems of the old system that must not exist (section 24): secrets in code, missing tables.
*/

test('no secret is written in the code: tokens and keys are read from the environment only', function () {
    $patterns = [
        'Discord webhook URL' => '~discord(?:app)?\.com/api/webhooks/\d+/[\w-]{20,}~i',
        'Cloudinary URL with credentials' => '~cloudinary://\d{6,}:[\w-]{10,}@~',
        'live payment key' => '~\b(?:sk|rk)_live_[0-9a-z]{10,}~i',
        'private key block' => '~-----BEGIN (?:RSA |EC )?PRIVATE KEY-----~',
        'hard-coded password' => '~(?:Hash::make|bcrypt)\(\s*[\'"](?!password-for-tests[\'"])[^\'"]+[\'"]~',
    ];

    $offenders = [];
    foreach (['app', 'config', 'routes', 'database', 'resources'] as $dir) {
        foreach (File::allFiles(base_path($dir)) as $file) {
            $source = $file->getContents();
            foreach ($patterns as $what => $pattern) {
                if (preg_match($pattern, $source)) {
                    $offenders[] = $what.' in '.$file->getRelativePathname();
                }
            }
        }
    }

    expect($offenders)->toBe([])
        ->and(config('yourflights.discord_webhook_url'))->toBe(env('DISCORD_WEBHOOK_URL'))
        ->and(config('yourflights.inquiry_api_key'))->toBe(env('INQUIRY_API_KEY'))
        ->and(config('yourflights.cloudinary_url'))->toBe(env('CLOUDINARY_URL'));

    expect(File::get(base_path('.gitignore')))->toMatch('~^\.env$~m');

    $example = File::get(base_path('.env.example'));
    foreach (['ADMIN_PASSWORD', 'INQUIRY_API_KEY', 'DISCORD_WEBHOOK_URL', 'CLOUDINARY_URL', 'APP_KEY'] as $key) {
        expect($example)->toMatch('~^'.$key.'=\s*$~m');
    }
})->group('SEC-02');

test('the migrations create every table of the data model', function () {
    $tables = [
        'users', 'roles', 'features', 'role_permissions', 'departments', 'designations', 'settings', 'lookup_values',
        'login_histories', 'notifications', 'audit_logs', 'customers', 'suppliers', 'airlines', 'invoice_counters',
        'bookings', 'booking_passengers', 'booking_payments', 'booking_notes', 'booking_stage_logs', 'documents',
        'draft_types', 'booking_drafts', 'reminder_logs', 'inquiries', 'follow_ups', 'agent_targets',
        'attendances', 'leaves', 'leave_days', 'leave_balances', 'holiday_allowances', 'holiday_entries',
        'restriction_rules', 'penalties', 'security_deposits', 'security_deposit_entries', 'advances', 'advance_repayments',
        'salaries', 'salary_lines', 'currencies', 'exchange_rates', 'supplier_payments', 'supplier_payment_booking',
        'supplier_costs', 'supplier_adjustments', 'bank_accounts', 'bank_statement_imports', 'bank_statement_lines',
        'jobs', 'failed_jobs', 'cache', 'sessions',
    ];

    $missing = array_values(array_filter($tables, fn (string $table): bool => ! Schema::hasTable($table)));

    expect($missing)->toBe([])
        ->and(Schema::hasColumns('bookings', ['invoice_no', 'invoice_seq', 'airline_segments', 'flight_details', 'deleted_at']))->toBeTrue()
        ->and(Schema::hasColumns('leaves', ['user_id', 'from_date', 'to_date']))->toBeTrue();
})->group('SEC-06');

test('the base seed is idempotent and running it twice changes nothing', function () {
    $counts = fn (): array => [
        Role::query()->count(), Feature::query()->count(), Setting::query()->count(),
        LookupValue::query()->count(), User::query()->count(),
    ];
    $before = $counts();

    $this->seed(DatabaseSeeder::class);

    expect($counts())->toBe($before)
        ->and(User::query()->where('email', config('yourflights.admin.email'))->count())->toBe(1);
})->group('SEC-06');
