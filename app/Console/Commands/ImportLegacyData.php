<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\Department;
use App\Models\Designation;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\UserService;
use App\Services\Audit\AuditLogger;
use App\Services\Booking\CustomerService;
use App\Services\Notifications\DiscordAlerts;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Import of the old YourFlight portal database (connection "legacy") into this app. It can be run again
 * with a newer dump: what is missing is created, what changed in the old portal is updated, and nothing
 * is duplicated.
 *
 * Re-runs never overwrite work done in this app: a booking, user or attendance row that was edited here
 * since the last import (the audit trail says so) is left as it is and listed. Nothing is ever deleted;
 * bookings that no longer exist in the old portal are only listed.
 *
 * Time zones: the old app stored record timestamps in Pakistan time (stored here in UTC) and
 * attendance check-in/out and shift times on the UTC clock (stored here in the attendance time zone).
 * Bookings keep their invoice numbers; the invoice counter continues after the highest one.
 * Payments: the old app kept only totals, so Bank Transfer payments are recorded to match the total
 * received (Full = the sale price when no amount was recorded). Nothing is e-mailed and no fines are created.
 * Inquiries: only genuine ones (the May 2026 bot flood and spam entries are skipped).
 * The old creator account is merged into this app's first Creator (its name, e-mail and password are kept).
 *
 * --fresh first deletes everything recorded in this app (test entries included), so that only the old portal's
 * data is left. Settings, roles, permissions, lookups, currencies, departments, bank accounts and the accounts
 * of staff who are in the old portal are kept, and so is the audit trail (the database does not let it be
 * deleted). Take a database backup before using it.
 */
#[Signature('legacy:import
    {--dry-run : Run everything inside a transaction and roll it back}
    {--fresh : First delete everything recorded in this app, so only the old portal\'s data is left}
    {--force : Do not ask before a --fresh run}')]
#[Description('Import or update users, bookings, passengers, payments, notes, attendance, inquiries and logins from the old portal database')]
class ImportLegacyData extends Command
{
    private const OLD_ZONE = 'Asia/Karachi';

    /** Dates (Pakistan time) of the inquiry bot flood. */
    private const FLOOD_FROM = '2026-05-28';

    private const FLOOD_TO = '2026-05-30';

    /** What --fresh empties: everything that is recorded while working, children before their parents. */
    private const RECORDED_TABLES = [
        'reminder_logs', 'follow_ups', 'inquiry_notes', 'inquiries', 'documents', 'booking_drafts', 'booking_stage_logs',
        'booking_notes', 'booking_payments', 'booking_passengers', 'supplier_payment_booking', 'supplier_adjustments',
        'supplier_costs', 'bank_statement_lines', 'bank_statement_imports', 'supplier_payments', 'bookings', 'customers',
        'attendances', 'login_histories', 'holiday_entries', 'salary_lines', 'salaries', 'penalties', 'advance_repayments',
        'advances', 'security_deposit_entries', 'security_deposits', 'holiday_allowances', 'leave_days', 'leaves',
        'leave_balances', 'agent_targets', 'notifications', 'jobs', 'job_batches', 'failed_jobs',
    ];

    private Connection $old;

    /** When the previous import finished (null on the first run). Work done here after this is never overwritten. */
    private ?Carbon $lastImport = null;

    /** @var array<int, int> old user id => new user id */
    private array $users = [];

    /** @var array<int, int> */
    private array $airlines = [];

    /** @var array<int, int> */
    private array $suppliers = [];

    /** @var array<int, int> old booking id => new booking id */
    private array $bookings = [];

    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<string> */
    private array $notes = [];

    public function handle(UserService $userService, CustomerService $customers, AuditLogger $audit): int
    {
        // Imported history is never announced on the company Discord.
        return DiscordAlerts::muted(fn (): int => $this->import($userService, $customers, $audit));
    }

    private function import(UserService $userService, CustomerService $customers, AuditLogger $audit): int
    {
        $this->old = DB::connection('legacy');
        $fresh = (bool) $this->option('fresh');

        $creator = User::query()->whereHas('role', fn ($q) => $q->where('slug', Role::CREATOR))->orderBy('id')->first();
        if ($creator === null) {
            $this->error('No Creator account exists yet. Run php artisan migrate --seed first.');

            return self::FAILURE;
        }

        if ($fresh && ! $this->option('dry-run') && ! $this->option('force')
            && ! $this->confirm('This DELETES every booking, payment, inquiry, attendance day, salary and fine recorded here, then imports the old portal. Do you have a backup and want to continue?')) {
            $this->warn('Nothing was changed.');

            return self::FAILURE;
        }

        $last = $fresh ? null : AuditLog::query()->where('event', 'imported')->max('created_at');
        $this->lastImport = $last ? Carbon::parse((string) $last, 'UTC') : null;

        auth()->setUser($creator);
        DB::beginTransaction();

        try {
            if ($fresh) {
                $this->deleteRecordedData($creator);
            }
            $this->importUsers($userService, $creator);
            $this->importReferenceData();
            $this->importBookings($customers, $audit);
            $this->importNotes();
            $this->importAttendance();
            $this->importInquiries();
            $this->importLogins();
            $this->listMissingBookings();
            // Every account gets its security deposit, holiday allowance and leave balance for this year.
            User::query()->get()->each(fn (User $user) => $userService->ensureAccounts($user));
            $audit->record('imported', null, null, $this->counts, $this->lastImport === null ? 'Old portal data import' : 'Old portal data update');
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Import failed, nothing was changed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->option('dry-run') ? DB::rollBack() : DB::commit();
        if ($fresh && ! $this->option('dry-run')) {
            $this->callSilently('cache:clear');
        }

        $this->table(['Imported', 'Rows'], collect($this->counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
        foreach ($this->notes as $note) {
            $this->line('  - '.$note);
        }
        $this->info($this->option('dry-run') ? 'Dry run: everything was rolled back.' : 'Import complete.');

        return self::SUCCESS;
    }

    /**
     * Delete everything recorded in this app, plus the accounts, suppliers and airlines the old portal does not have.
     */
    private function deleteRecordedData(User $creator): void
    {
        foreach (self::RECORDED_TABLES as $table) {
            DB::table($table)->delete();
        }
        DB::table('invoice_counters')->update(['last_number' => 0]);

        $emails = $this->old->table('users')->pluck('email')->map(fn ($email) => Str::lower(trim((string) $email)))->all();
        $extra = User::withTrashed()->with('role')->whereKeyNot($creator->id)->get()
            ->reject(fn (User $user) => $user->role?->slug === Role::CREATOR || in_array(Str::lower($user->email), $emails, true));
        foreach ($extra as $user) {
            DB::table('users')->where('id', $user->id)->delete();
            $this->notes[] = "Account removed (not in the old portal): {$user->name}.";
        }

        DB::table('suppliers')->whereNotIn('name', $this->old->table('suppliers')->pluck('name')->all())->delete();
        DB::table('airlines')->whereNotIn('code', $this->old->table('airlines')->pluck('code')->map(fn ($code) => $this->clip($code, 10))->all())->delete();
    }

    private function importUsers(UserService $userService, User $creator): void
    {
        $roles = Role::query()->pluck('id', 'slug');
        $oldRoles = $this->old->table('roles')->pluck('name', 'id');
        $departments = $this->old->table('departments')->pluck('name', 'id');
        $designations = $this->old->table('designations')->pluck('name', 'id');
        $vehicles = $this->old->table('vehicles')->get()->keyBy('id');

        foreach ($this->old->table('users')->orderBy('id')->get() as $old) {
            $roleName = Str::lower((string) ($oldRoles[$old->role_id] ?? ''));
            $profile = array_filter([
                'phone' => $this->clip($old->phone, 40),
                'id_number' => $old->cnic ?: null,
                'joining_date' => $this->date($old->joindate),
                'address_current' => $old->currAddress ?: null,
                'address_permanent' => $old->perAddress ?: null,
                'degrees' => trim(implode(', ', array_filter([$old->lastDegree, $old->currDegree]))) ?: null,
                'emergency_contact_name' => trim(implode(' · ', array_filter([$old->emgContactName, $old->emgContactRelation]))) ?: null,
                'emergency_contact_phone' => $old->emgContactNumber ?: null,
                'vehicle' => isset($vehicles[$old->vehicle_id]) ? trim($vehicles[$old->vehicle_id]->vehicle_type.' '.$vehicles[$old->vehicle_id]->vehicle_number) : null,
                'shift_start' => $this->utcClockToAttendance($old->working_checkIn),
                'shift_end' => $this->utcClockToAttendance($old->working_checkout),
            ], fn ($v) => $v !== null && $v !== '');

            if ($roleName === Role::CREATOR) {
                // Merge into the existing Creator: keep its name, e-mail and password; fill what it does not have yet.
                // The shift of the old account is applied on the first import only (later it may have been edited here).
                $fill = collect($profile)->filter(fn ($value, $key) => blank($creator->getAttribute($key)) || ($this->lastImport === null && in_array($key, ['shift_start', 'shift_end'], true)))->all();
                if ((float) $creator->basic_salary === 0.0 && (int) $old->basic_salary > 0) {
                    $fill['basic_salary'] = $old->basic_salary;
                }
                if ((float) $creator->security_amount === 0.0 && (int) $old->Security > 0) {
                    $fill['security_amount'] = $old->Security;
                }
                $creator->forceFill($fill)->save();
                $this->users[$old->id] = $creator->id;
                $this->bump('users merged into the current Creator');

                continue;
            }

            $desired = [
                'basic_salary' => (int) $old->basic_salary,
                'security_amount' => (int) $old->Security,
                'holiday_days' => (int) ($old->total_holiday ?? 0),
                'department_id' => isset($departments[$old->dept_id]) ? Department::query()->firstOrCreate(['name' => $departments[$old->dept_id]])->id : null,
                'designation_id' => isset($designations[$old->desig_id]) ? Designation::query()->firstOrCreate(['name' => $designations[$old->desig_id] === 'Sales' ? 'Agent' : $designations[$old->desig_id]])->id : null,
                ...$profile,
            ];

            $existing = User::withTrashed()->whereRaw('lower(email) = ?', [Str::lower(trim($old->email))])->first();
            if ($existing !== null) {
                $this->users[$old->id] = $existing->id;
                $this->updateUser($existing, $desired);

                continue;
            }

            $user = $userService->create([
                'name' => $old->name,
                'email' => Str::lower(trim($old->email)),
                'password' => Str::random(40),
                'role_id' => $roles[$this->roleFor($roleName)],
                'is_active' => true,
                'must_change_password' => false,
                ...$desired,
                'shift_start' => $profile['shift_start'] ?? '09:00',
                'shift_end' => $profile['shift_end'] ?? '18:00',
            ], null);

            // Keep the old password hash (bcrypt) so staff sign in with their existing passwords.
            DB::table('users')->where('id', $user->id)->update([
                'password' => $old->password,
                'created_at' => $this->utc($old->created_at),
                'last_seen_at' => $this->utc($old->last_seen),
            ]);
            $this->users[$old->id] = $user->id;
            $this->bump('users');

            if (($profile['shift_end'] ?? null) !== null && ($profile['shift_end'] <= ($profile['shift_start'] ?? '00:00'))) {
                $this->notes[] = "{$old->name}: overnight shift {$profile['shift_start']}–{$profile['shift_end']} ({$this->attendanceZone()}).";
            }
        }
    }

    /**
     * Apply what changed for a user already imported (salary, shift, profile), unless they were edited here since.
     *
     * @param  array<string, mixed>  $desired
     */
    private function updateUser(User $user, array $desired): void
    {
        $changes = collect($desired)->filter(fn ($value, $key) => ! $this->same($user->getRawOriginal($key), $value))->all();
        if ($changes === []) {
            return;
        }

        if ($this->editedHere('user', $user->id)) {
            $this->notes[] = "{$user->name}: changed in the old portal (".implode(', ', array_keys($changes)).') but also edited here since the last import, so it was left as it is.';

            return;
        }

        $summary = collect($changes)->map(fn ($new, $key) => $key.' '.($user->getRawOriginal($key) ?? '—').' → '.$new)->implode(', ');
        $user->forceFill($changes)->save();
        $this->bump('users updated');
        $this->notes[] = "{$user->name}: {$summary}.";
    }

    private function importReferenceData(): void
    {
        foreach ($this->old->table('airlines')->get() as $old) {
            $airline = DB::table('airlines')->where('code', $this->clip($old->code, 10))->first();
            if ($airline === null) {
                $this->bump('airlines added');
            }
            $this->airlines[$old->id] = $airline->id ?? DB::table('airlines')->insertGetId([
                'code' => $this->clip($old->code, 10), 'name' => $old->name, 'via_note' => $old->via ?: null,
                'created_at' => $this->utc($old->created_at), 'updated_at' => $this->utc($old->updated_at),
            ]);
        }

        foreach ($this->old->table('suppliers')->get() as $old) {
            $supplier = DB::table('suppliers')->where('name', $old->name)->first();
            if ($supplier === null) {
                $this->bump('suppliers added');
            }
            $this->suppliers[$old->id] = $supplier->id ?? DB::table('suppliers')->insertGetId([
                'name' => $old->name, 'billing_currency' => 'GBP', 'is_active' => true,
                'created_at' => $this->utc($old->created_at), 'updated_at' => $this->utc($old->updated_at),
            ]);
        }

        // The old portal used the title "Mstr" (Master), which the lookup list does not have yet.
        LookupValue::query()->firstOrCreate(['group' => 'titles', 'key' => 'mstr'], ['label' => 'Mstr', 'sort' => 70, 'is_active' => true]);
    }

    private function importBookings(CustomerService $customers, AuditLogger $audit): void
    {
        $passengers = $this->old->table('passengers')->orderBy('id')->get()->groupBy('booking_id');
        $airlineVia = $this->old->table('airlines')->pluck('via', 'id');
        $maxSeq = 0;

        foreach ($this->old->table('bookings')->orderBy('id')->get() as $old) {
            $maxSeq = max($maxSeq, (int) preg_replace('/\D/', '', $old->invoice_number));
            $rows = $passengers->get($old->id, collect());
            $existing = Booking::withTrashed()->where('invoice_no', $old->invoice_number)->first();

            if ($existing === null) {
                $this->createBooking($old, $rows, (string) ($airlineVia[$old->airline_id] ?? ''), $customers, $audit);
            } elseif ($existing->trashed()) {
                $this->bookings[$old->id] = $existing->id;
                $this->notes[] = "{$old->invoice_number}: deleted here, so the old portal's copy was not imported.";
            } else {
                $this->bookings[$old->id] = $existing->id;
                $this->updateBooking($existing, $old, $rows, (string) ($airlineVia[$old->airline_id] ?? ''), $audit);
            }
        }

        $stored = (int) DB::table('invoice_counters')->where('name', 'booking')->value('last_number');
        DB::table('invoice_counters')->updateOrInsert(['name' => 'booking'], ['last_number' => max($maxSeq, $stored), 'updated_at' => now()]);
        $this->notes[] = 'Invoice counter at '.max($maxSeq, $stored).': the next new booking is '.Settings::string('invoice_prefix', 'YFHL').(max($maxSeq, $stored) + 1).'.';
    }

    /**
     * Every column of a booking as this app stores it, derived from the old row.
     *
     * @param  Collection<int, object>  $rows  the passengers of the booking
     * @return array<string, mixed>
     */
    private function bookingColumns(object $old, Collection $rows, string $via): array
    {
        $title = Str::lower($old->title);
        $sale = round((float) $old->sale_price, 2);
        $cost = round((float) $old->supplier_cost, 2);
        $isFull = $old->payment_type === 'Full';
        $received = $this->receivedOf($old);
        $oneWay = $old->flight_type === 'One-Way';
        $withStop = $old->stop_over === 'Indirect';
        $segments = trim((string) $old->airline_segments);
        $baggage = (int) $old->baggage > 0 ? $old->baggage.' '.Str::plural('piece', (int) $old->baggage) : null;
        if ($baggage !== null) {
            $segments = trim($segments."\nBaggage: ".$baggage);
        }
        $updatedAt = $this->utc($old->updated_at) ?? $this->utc($old->created_at);
        $stage = in_array($old->booking_stage, ['booking', 'issued', 'clear'], true) ? $old->booking_stage : 'booking';

        return [
            'created_by' => $this->users[$old->user_id],
            'supplier_id' => $this->suppliers[$old->supplier_id],
            'airline_id' => $this->airlines[$old->airline_id],
            'title' => $title,
            'customer_name' => $old->cus_name,
            'phone' => $this->clip($old->phone, 40),
            'email' => $old->email,
            'post_code' => $this->clip($old->post_code, 20),
            'departure_airport' => $old->dept_loc,
            'destination' => $old->dest_loc,
            'departure_date' => $old->dept_date,
            'return_date' => $oneWay ? null : $old->return_date,
            'flight_type' => $oneWay ? 'one_way' : 'round',
            'booking_class' => match ($old->flight_class) {
                'Premium-Economy' => 'premium_economy', 'Business-Class' => 'business', 'First-Class' => 'first', default => 'economy',
            },
            'stopover_type' => $withStop ? 'with_stop' : 'direct',
            'stopover_detail' => $withStop ? ($via ?: 'Not recorded in the old portal') : null,
            'pnr' => $old->booking_conf_num,
            'passengers_count' => max(1, $rows->count() ?: (int) $old->no_passengers),
            'flight_details' => $old->flight_details,
            'airline_segments' => $segments !== '' ? $segments : null,
            // Printed on the invoice. Left alone when the old portal had none, so a value typed here stays.
            ...($baggage !== null ? ['baggage' => $baggage] : []),
            'supplier_cost_amount' => $cost,
            'supplier_cost_currency' => 'GBP',
            'exchange_rate_used' => 1,
            'exchange_rate_overridden' => false,
            'supplier_cost_gbp' => $cost,
            'sale_price' => $sale,
            'card_charges_total' => 0,
            'profit' => round($sale - $cost, 2),
            'payment_method' => 'bank_transfer',
            'payment_type' => $isFull ? 'full' : 'partial',
            'due_date' => $old->due_date,
            'received_total' => $received,
            'remaining' => round($sale - $received, 2),
            'stage' => $stage,
            'issued_at' => in_array($stage, ['issued', 'clear'], true) ? $updatedAt : null,
            'cleared_at' => $stage === 'clear' ? $updatedAt : null,
        ];
    }

    private function receivedOf(object $old): float
    {
        $sale = round((float) $old->sale_price, 2);

        return $old->recived_amount !== null ? round((float) $old->recived_amount, 2) : ($old->payment_type === 'Full' ? $sale : 0.0);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array<string, mixed>>
     */
    private function passengerColumns(Collection $rows, ?string $createdAt): array
    {
        $columns = [];
        foreach ($rows->values() as $position => $p) {
            $columns[] = [
                'position' => $position + 1, 'title' => Str::lower($p->title),
                'first_name' => $p->f_name, 'middle_name' => $p->m_name ?: null, 'surname' => $p->sr_name,
                'date_of_birth' => $p->age, 'fare' => round((float) $p->price, 2), 'admin_fees' => 0, 'additional_taxes' => 0,
                'card_charges_deduction' => 0, 'payment_received_from_card' => 0,
                'created_at' => $this->utc($p->created_at) ?? $createdAt, 'updated_at' => $this->utc($p->updated_at) ?? $createdAt,
            ];
        }

        return $columns;
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    private function createBooking(object $old, Collection $rows, string $via, CustomerService $customers, AuditLogger $audit): void
    {
        $createdAt = $this->utc($old->created_at);
        $updatedAt = $this->utc($old->updated_at) ?? $createdAt;
        $seq = (int) preg_replace('/\D/', '', $old->invoice_number);

        $customer = $customers->findOrCreate([
            'title' => Str::lower($old->title), 'name' => $old->cus_name, 'phone' => $this->clip($old->phone, 40),
            'email' => $old->email, 'post_code' => $this->clip($old->post_code, 20),
        ]);

        $columns = $this->bookingColumns($old, $rows, $via);
        $id = DB::table('bookings')->insertGetId([
            'invoice_no' => $old->invoice_number, 'invoice_seq' => $seq, 'customer_id' => $customer->id,
            ...$columns,
            'created_at' => $createdAt, 'updated_at' => $updatedAt,
        ]);
        $this->bookings[$old->id] = $id;
        $this->bump('bookings');

        foreach ($this->passengerColumns($rows, $createdAt) as $passenger) {
            DB::table('booking_passengers')->insert(['booking_id' => $id, ...$passenger]);
            $this->bump('passengers');
        }

        $received = $this->receivedOf($old);
        if ($received > 0) {
            DB::table('booking_payments')->insert([
                'booking_id' => $id, 'amount' => $received, 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => $received,
                'method' => 'bank_transfer', 'source' => 'bank_transfer',
                'paid_at' => Carbon::parse($old->created_at, self::OLD_ZONE)->toDateString(),
                'reference' => 'Imported', 'note' => 'Imported from the old portal'.($old->recived_amount === null ? ' (paid in full, amount not recorded there)' : ''),
                'received_by' => $this->users[$old->user_id], 'created_at' => $createdAt, 'updated_at' => $createdAt,
            ]);
            $this->bump('payments (Bank Transfer)');
        }

        $sale = round((float) $old->sale_price, 2);
        if ($old->recived_amount !== null && $old->remaining_amount !== null && abs($sale - $received - (float) $old->remaining_amount) > 0.01) {
            $this->notes[] = "{$old->invoice_number}: old remaining {$old->remaining_amount} did not match sale − received; recalculated as ".number_format($sale - $received, 2).'.';
        }
        if ($rows->count() !== (int) $old->no_passengers) {
            $this->notes[] = "{$old->invoice_number}: old passenger count {$old->no_passengers}, passenger rows {$rows->count()}.";
        }

        $audit->record('created', Booking::query()->find($id), null, ['source' => 'Imported from the old portal'], $old->invoice_number, $id);
    }

    /**
     * Bring a booking that was imported earlier in line with the old portal (stage, money, dates, passengers,
     * payments), unless it was edited here since the last import.
     *
     * @param  Collection<int, object>  $rows
     */
    private function updateBooking(Booking $booking, object $old, Collection $rows, string $via, AuditLogger $audit): void
    {
        $columns = $this->bookingColumns($old, $rows, $via);
        $current = (array) DB::table('bookings')->where('id', $booking->id)->first();
        $derived = ['issued_at', 'cleared_at'];

        $changes = [];
        foreach ($columns as $key => $value) {
            if (in_array($key, $derived, true)) {
                continue;
            }
            if (! $this->same($current[$key] ?? null, $value)) {
                $changes[$key] = $value;
            }
        }
        if (isset($changes['stage'])) {
            $changes['issued_at'] = $columns['issued_at'];
            $changes['cleared_at'] = $columns['cleared_at'];
        }

        $existingPassengers = DB::table('booking_passengers')->where('booking_id', $booking->id)->orderBy('position')->get(['first_name', 'middle_name', 'surname', 'date_of_birth', 'fare', 'title'])->map(fn ($p) => (array) $p)->all();
        $wantedPassengers = $this->passengerColumns($rows, null);
        $passengersChanged = count($existingPassengers) !== count($wantedPassengers)
            || collect($wantedPassengers)->contains(fn ($want, $i) => collect(['first_name', 'middle_name', 'surname', 'date_of_birth', 'fare', 'title'])->contains(fn ($k) => ! $this->same($existingPassengers[$i][$k] ?? null, $want[$k])));

        if ($changes === [] && ! $passengersChanged) {
            return;
        }

        if ($this->editedHere('booking', $booking->id)) {
            $this->notes[] = "{$old->invoice_number}: changed in the old portal (".implode(', ', array_keys($changes) ?: ['passengers']).') but also edited here since the last import, so it was left as it is.';

            return;
        }

        $before = array_intersect_key($current, $changes);
        $updatedAt = $this->utc($old->updated_at) ?? now()->toDateTimeString();
        DB::table('bookings')->where('id', $booking->id)->update([...$changes, 'updated_at' => $updatedAt]);
        $this->bump('bookings updated');

        if ($passengersChanged) {
            DB::table('booking_passengers')->where('booking_id', $booking->id)->delete();
            foreach ($wantedPassengers as $passenger) {
                DB::table('booking_passengers')->insert(['booking_id' => $booking->id, ...$passenger, 'created_at' => $updatedAt, 'updated_at' => $updatedAt]);
            }
            $this->bump('bookings with passengers replaced');
        }

        $this->syncPayments($booking->id, $old, $columns['received_total'], $updatedAt);

        $summary = collect($changes)->except(['issued_at', 'cleared_at'])->map(fn ($new, $key) => $key.' '.($before[$key] ?? '—').' → '.$new)->implode(', ');
        $this->notes[] = "{$old->invoice_number}: ".($summary !== '' ? $summary : 'passengers changed').'.';
        $audit->record('updated', Booking::query()->find($booking->id), $before, $changes, $old->invoice_number, $booking->id);
    }

    /**
     * Make the recorded payments add up to the total now received: an increase is a new payment dated when the
     * old portal last changed the booking; a decrease is taken off the newest payments.
     */
    private function syncPayments(int $bookingId, object $old, float $received, string $updatedAt): void
    {
        $paid = round((float) DB::table('booking_payments')->where('booking_id', $bookingId)->sum('amount_gbp'), 2);
        $delta = round($received - $paid, 2);

        if ($delta > 0) {
            DB::table('booking_payments')->insert([
                'booking_id' => $bookingId, 'amount' => $delta, 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => $delta,
                'method' => 'bank_transfer', 'source' => 'bank_transfer',
                'paid_at' => Carbon::parse($updatedAt, 'UTC')->timezone(self::OLD_ZONE)->toDateString(),
                'reference' => 'Imported', 'note' => 'Imported from the old portal (received amount increased there)',
                'received_by' => $this->users[$old->user_id], 'created_at' => $updatedAt, 'updated_at' => $updatedAt,
            ]);
            $this->bump('payments added (Bank Transfer)');

            return;
        }

        $reduce = -$delta;
        foreach (DB::table('booking_payments')->where('booking_id', $bookingId)->orderByDesc('id')->get() as $payment) {
            if ($reduce <= 0) {
                break;
            }
            $take = min($reduce, (float) $payment->amount_gbp);
            $left = round((float) $payment->amount_gbp - $take, 2);
            $left > 0
                ? DB::table('booking_payments')->where('id', $payment->id)->update(['amount' => $left, 'amount_gbp' => $left, 'updated_at' => $updatedAt])
                : DB::table('booking_payments')->where('id', $payment->id)->delete();
            $reduce = round($reduce - $take, 2);
            $this->bump('payments reduced');
        }
    }

    private function importNotes(): void
    {
        foreach ($this->old->table('comments')->orderBy('id')->get() as $old) {
            $bookingId = $this->bookings[$old->booking_id] ?? null;
            if ($bookingId === null) {
                continue;
            }
            $createdAt = $this->utc($old->created_at);
            if (DB::table('booking_notes')->where(['booking_id' => $bookingId, 'body' => $old->text, 'created_at' => $createdAt])->exists()) {
                continue;
            }
            DB::table('booking_notes')->insert([
                'booking_id' => $bookingId, 'user_id' => $this->users[$old->user_id] ?? null, 'body' => $old->text,
                'created_at' => $createdAt, 'updated_at' => $this->utc($old->updated_at),
            ]);
            $this->bump('booking notes');
        }
    }

    private function importAttendance(): void
    {
        foreach ($this->old->table('attandances')->orderBy('id')->get() as $old) {
            $userId = $this->users[$old->user_id];
            $values = [
                'check_in' => $this->utcClockToAttendance($old->check_in, $old->date) ?? '00:00:00',
                'check_out' => $this->utcClockToAttendance($old->check_out, $old->date),
                'is_late' => (bool) $old->is_late,
                'left_early' => (bool) $old->left_early,
            ];

            $existing = DB::table('attendances')->where('user_id', $userId)->whereDate('date', $old->date)->first();
            if ($existing === null) {
                DB::table('attendances')->insert(['user_id' => $userId, 'date' => $old->date, ...$values, 'created_at' => $this->utc($old->created_at), 'updated_at' => $this->utc($old->updated_at)]);
                $this->bump('attendance days');

                continue;
            }

            $changes = collect($values)->filter(fn ($value, $key) => ! $this->same($existing->{$key}, $value))->all();
            // Attendance has no audit trail: a row touched here (a sign-out, say) is newer than the old portal's own record of it.
            $touchedHere = Carbon::parse($existing->updated_at, 'UTC')->gt(Carbon::parse($this->utc($old->updated_at) ?? '1970-01-01', 'UTC'));
            // Only the same sign-in is brought up to date (e.g. a sign-out added later); a different first sign-in of that
            // day (one in each system) leaves the row here as it is.
            if ($changes !== [] && ! $touchedHere && $this->same($existing->check_in, $values['check_in'])) {
                DB::table('attendances')->where('id', $existing->id)->update([...$changes, 'updated_at' => $this->utc($old->updated_at) ?? now()]);
                $this->bump('attendance days updated');
            }
        }
    }

    private function importInquiries(): void
    {
        $seen = [];

        foreach ($this->old->table('inquiries')->orderBy('id')->get() as $old) {
            // Inquiries are one-off website submissions: a re-run only brings those that arrived after the previous
            // import (earlier ones were already handled, including the spam and tests deliberately left out or deleted).
            if ($this->lastImport !== null && Carbon::parse($old->created_at, self::OLD_ZONE)->utc()->lte($this->lastImport)) {
                continue;
            }

            $day = Carbon::parse($old->created_at, self::OLD_ZONE)->toDateString();
            $spam = ($day >= self::FLOOD_FROM && $day <= self::FLOOD_TO)
                || preg_match('/[a-zA-Z]{3,}/', (string) $old->phone)
                || preg_match('/http|www\.|<a /i', $old->name.' '.$old->destination)
                // Staff tests of the website form: test-like names or e-mails, the company's own name,
                // the first airport of the form's list (Londolovit, Papua New Guinea), or a "test" route.
                || preg_match('/\b(te?st(ing)?|tstg|tsting|checking|dummy)\b|your flight hub/i', (string) $old->name)
                || preg_match('/^test|testing|@admin\.com$/i', (string) $old->email)
                || preg_match('/londolovit|\btest\b/i', $old->departure.' '.$old->destination);
            $key = Str::lower(implode('|', [$old->name, $old->email, $old->phone, $old->destination, $day]));
            if ($spam || isset($seen[$key])) {
                $this->bump('inquiries skipped (spam or duplicate)');

                continue;
            }
            $seen[$key] = true;

            $createdAt = $this->utc($old->created_at);
            if (DB::table('inquiries')->where(['name' => $old->name, 'created_at' => $createdAt])->exists()) {
                continue;
            }

            $parts = array_filter([
                trim(($old->departure ?: '?').' → '.($old->destination ?: '?')),
                $old->checkindate ? 'depart '.$old->checkindate : null,
                $old->checkoutdate ? 'return '.$old->checkoutdate : null,
                $old->flightType ?: null,
                $old->type ? $old->type.' class' : null,
                $old->airline ? 'airline '.$old->airline : null,
                trim(implode(', ', array_filter([
                    $old->adult ? $old->adult.' adult(s)' : null, $old->children ? $old->children.' child(ren)' : null, $old->infant ? $old->infant.' infant(s)' : null,
                ]))) ?: null,
            ]);

            $message = 'Flight inquiry: '.implode(' · ', $parts);
            $inquiryId = DB::table('inquiries')->insertGetId([
                'name' => $old->name, 'email' => $old->email ?: null, 'phone' => $this->clip($old->phone, 40),
                'message' => $message, 'source_url' => null, 'status' => 'intake',
                'inquiry_date' => $day, 'departure' => $this->clip($old->departure, 120), 'destination' => $this->clip($old->destination, 120),
                'departure_date' => $this->inquiryDate($old->checkindate), 'return_date' => $this->inquiryDate($old->checkoutdate),
                'passengers_count' => min(99, (int) $old->adult + (int) $old->children + (int) $old->infant) ?: null,
                'created_at' => $createdAt, 'updated_at' => $this->utc($old->updated_at),
            ]);
            DB::table('inquiry_notes')->insert(['inquiry_id' => $inquiryId, 'user_id' => null, 'body' => $message, 'created_at' => $createdAt, 'updated_at' => $createdAt]);
            $this->bump('inquiries');
        }
    }

    /**
     * The website sent dates as text; anything that is not a date is left empty.
     */
    private function inquiryDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? substr($value, 0, 10) : null;
    }

    private function importLogins(): void
    {
        foreach ($this->old->table('authentication_log')->whereNotNull('login_at')->orderBy('id')->get() as $old) {
            if (! isset($this->users[$old->authenticatable_id])) {
                continue;
            }
            $at = $this->utc($old->login_at);
            if (DB::table('login_histories')->where(['user_id' => $this->users[$old->authenticatable_id], 'logged_in_at' => $at])->exists()) {
                continue;
            }
            DB::table('login_histories')->insert([
                'user_id' => $this->users[$old->authenticatable_id], 'ip' => $this->clip($old->ip_address, 45),
                'user_agent' => $this->clip($old->user_agent, 500), 'device' => null, 'logged_in_at' => $at,
            ]);
            $this->bump('sign-in history');
        }
    }

    /**
     * Bookings of the old numbering that are here but no longer in the old portal. Never deleted, only listed.
     */
    private function listMissingBookings(): void
    {
        $dump = $this->old->table('bookings')->pluck('invoice_number')->all();
        $max = (int) collect($dump)->map(fn ($n) => (int) preg_replace('/\D/', '', $n))->max();

        Booking::query()->where('invoice_seq', '<=', $max)->whereNotIn('invoice_no', $dump)->orderBy('invoice_seq')->get()
            ->each(function (Booking $b): void {
                $this->bump('bookings no longer in the old portal (kept)');
                $this->notes[] = "{$b->invoice_no} ({$b->customer_name}, sale ".number_format((float) $b->sale_price, 2).') is here but no longer in the old portal. It was kept: delete it here if it was removed on purpose.';
            });
    }

    private function roleFor(string $oldRole): string
    {
        return match ($oldRole) {
            'manager', 'admin' => 'team-manager',
            'executive' => 'team-leader',
            default => 'agent',
        };
    }

    /**
     * Was this record ever changed through the web app? Changes made by commands (this import, tinker) are logged
     * with the agent "Symfony"; a person in a browser leaves their browser's name. Such edits always win over the
     * old portal, today and on every later import.
     */
    private function editedHere(string $kind, int $id): bool
    {
        // After --fresh the old portal is the only source.
        if ($this->option('fresh')) {
            return false;
        }

        // A note added here is no conflict; anything else done on the booking (edit, payment, stage move) is.
        return AuditLog::query()
            ->when(
                $kind === 'booking',
                fn ($q) => $q->where('booking_id', $id)->where('auditable_type', '!=', (new BookingNote)->getMorphClass()),
                fn ($q) => $q->where('auditable_type', (new User)->getMorphClass())->where('auditable_id', $id)->where('event', '!=', 'created'),
            )
            ->whereNotNull('user_agent')
            ->whereNotIn('user_agent', ['', 'Symfony'])
            ->exists();
    }

    /**
     * Equal as this app stores it: numbers compare by value, empty and null are the same.
     */
    private function same(mixed $stored, mixed $wanted): bool
    {
        if (blank($stored) && blank($wanted)) {
            return true;
        }
        if (is_bool($wanted) || is_bool($stored)) {
            return (bool) $stored === (bool) $wanted;
        }
        if (is_numeric($stored) && is_numeric($wanted)) {
            return abs((float) $stored - (float) $wanted) < 0.005;
        }

        return trim((string) $stored) === trim((string) $wanted);
    }

    /** Old record timestamp (Pakistan time) → UTC for storage. */
    private function utc(?string $value): ?string
    {
        return $value ? Carbon::parse($value, self::OLD_ZONE)->utc()->toDateTimeString() : null;
    }

    /** Old clock time on the UTC clock → time in the attendance time zone. */
    private function utcClockToAttendance(?string $time, ?string $date = '2026-01-15'): ?string
    {
        if (blank($time)) {
            return null;
        }

        return Carbon::parse(($date ?? '2026-01-15').' '.$time, 'UTC')->timezone($this->attendanceZone())->format('H:i:s');
    }

    private function attendanceZone(): string
    {
        return Settings::attendanceTimezone();
    }

    private function date(?string $value): ?string
    {
        try {
            return blank($value) ? null : Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function clip(?string $value, int $length): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $length);
    }

    private function bump(string $key): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }
}
