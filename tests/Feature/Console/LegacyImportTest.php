<?php

use App\Models\Booking;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Loading the old portal's data, and "--fresh": nothing but that data is left.
*/

/**
 * A tiny copy of the old portal's database: one agent, one supplier, one airline and one booking.
 */
function fakeOldPortal(): void
{
    config()->set('database.connections.legacy', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    DB::purge('legacy');

    $tables = [
        'users' => ['name', 'email', 'role_id', 'password', 'phone', 'cnic', 'joindate', 'currAddress', 'perAddress', 'lastDegree', 'currDegree', 'emgContactName', 'emgContactRelation', 'emgContactNumber', 'vehicle_id', 'working_checkIn', 'working_checkout', 'basic_salary', 'Security', 'total_holiday', 'dept_id', 'desig_id', 'last_seen'],
        'roles' => ['name'],
        'departments' => ['name'],
        'designations' => ['name'],
        'vehicles' => ['vehicle_type', 'vehicle_number'],
        'airlines' => ['code', 'name', 'via'],
        'suppliers' => ['name'],
        'bookings' => ['supplier_id', 'user_id', 'title', 'invoice_number', 'cus_name', 'phone', 'email', 'post_code', 'baggage', 'booking_conf_num', 'dept_loc', 'dest_loc', 'dept_date', 'return_date', 'flight_type', 'flight_class', 'airline_id', 'flight_details', 'airline_segments', 'sale_price', 'supplier_cost', 'payment_type', 'recived_amount', 'due_date', 'no_passengers', 'stop_over', 'booking_stage'],
        'passengers' => ['booking_id', 'title', 'f_name', 'm_name', 'sr_name', 'age', 'price'],
        'comments' => ['booking_id', 'user_id', 'text'],
        'attandances' => ['user_id', 'date', 'check_in', 'check_out', 'is_late', 'left_early'],
        'inquiries' => ['name'],
        'authentication_log' => ['authenticatable_id', 'login_at'],
    ];
    foreach ($tables as $table => $columns) {
        Schema::connection('legacy')->create($table, function (Blueprint $blueprint) use ($columns): void {
            $blueprint->increments('id');
            foreach ($columns as $column) {
                $blueprint->string($column)->nullable();
            }
            $blueprint->timestamps();
        });
    }

    $old = DB::connection('legacy');
    $old->table('roles')->insert(['id' => 1, 'name' => 'agent']);
    $old->table('users')->insert(['id' => 5, 'name' => 'Real Agent', 'email' => 'real.agent@example.test', 'role_id' => 1, 'password' => bcrypt('old-portal-pass'), 'basic_salary' => 40000, 'Security' => 0, 'total_holiday' => 7]);
    $old->table('airlines')->insert(['id' => 1, 'code' => 'ZZ', 'name' => 'Real Air']);
    $old->table('suppliers')->insert(['id' => 1, 'name' => 'Real Supplier']);
    $old->table('bookings')->insert([
        'id' => 1, 'supplier_id' => 1, 'user_id' => 5, 'title' => 'Mr', 'invoice_number' => 'YFHL7', 'cus_name' => 'Real Customer',
        'phone' => '07000 000000', 'email' => 'customer@example.test', 'baggage' => 2, 'booking_conf_num' => 'ABC123', 'dept_loc' => 'London LHR', 'dest_loc' => 'Lahore LHE',
        'dept_date' => '2027-01-10', 'flight_type' => 'One-Way', 'flight_class' => 'Economy', 'airline_id' => 1, 'sale_price' => 500, 'supplier_cost' => 400,
        'payment_type' => 'Full', 'due_date' => '2026-12-20', 'no_passengers' => 1, 'stop_over' => 'Direct', 'booking_stage' => 'booking', 'created_at' => '2026-11-01 10:00:00',
    ]);
}

test('a fresh import leaves only the old portal\'s data and keeps the Creator', function () {
    $creator = userWithRole(Role::CREATOR);
    $demo = userWithRole('agent', ['email' => 'demo.agent@example.test']);
    Booking::factory()->ownedBy($demo)->create(['invoice_no' => 'YFHL999', 'invoice_seq' => 999]);
    Supplier::factory()->create(['name' => 'Demo Supplier']);
    DB::table('invoice_counters')->updateOrInsert(['name' => 'booking'], ['last_number' => 999]);
    fakeOldPortal();

    $this->artisan('legacy:import', ['--fresh' => true, '--force' => true])->assertSuccessful();

    expect(Booking::withTrashed()->pluck('invoice_no')->all())->toBe(['YFHL7'])
        ->and(Booking::query()->value('baggage'))->toBe('2 pieces')
        ->and(Supplier::query()->pluck('name')->all())->toBe(['Real Supplier'])
        ->and(User::withTrashed()->whereKey($demo->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($creator->id)->exists())->toBeTrue()
        ->and((int) DB::table('invoice_counters')->where('name', 'booking')->value('last_number'))->toBe(7);

    $agent = User::query()->where('email', 'real.agent@example.test')->firstOrFail();
    expect($agent->securityDeposit)->not->toBeNull()
        ->and($agent->holidayAllowances()->count())->toBe(1)
        ->and($agent->leaveBalances()->count())->toBe(1);
})->group('IMP-01');

test('a fresh import changes nothing until it is confirmed', function () {
    Booking::factory()->ownedBy(userWithRole('agent'))->create(['invoice_no' => 'YFHL999']);
    userWithRole(Role::CREATOR);
    fakeOldPortal();

    $this->artisan('legacy:import', ['--fresh' => true])
        ->expectsConfirmation('This DELETES every booking, payment, inquiry, attendance day, salary and fine recorded here, then imports the old portal. Do you have a backup and want to continue?', 'no')
        ->assertFailed();

    expect(Booking::query()->pluck('invoice_no')->all())->toBe(['YFHL999']);
})->group('IMP-01');
