<?php

namespace Database\Seeders;

use App\Enums\BookingStage;
use App\Enums\FollowUpType;
use App\Enums\InquiryStatus;
use App\Models\AgentTarget;
use App\Models\Airline;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\Booking;
use App\Models\Department;
use App\Models\Designation;
use App\Models\ExchangeRate;
use App\Models\FollowUp;
use App\Models\Inquiry;
use App\Models\Penalty;
use App\Models\RestrictionRule;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Access\UserService;
use App\Services\Booking\BookingService;
use App\Services\Payroll\PayrollService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Clearly fake demo data: php artisan db:seed --class=DemoSeeder
 *
 * Demo staff sign in with the ADMIN_PASSWORD from .env (no password is written in code).
 * Safe to run twice: it stops when the demo users already exist.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        if (User::query()->where('email', 'demo.manager@example.test')->exists()) {
            $this->command?->info('Demo data already present, nothing to do.');

            return;
        }

        $password = (string) config('yourflights.admin.password');
        if (strlen($password) < 10) {
            throw new RuntimeException('Set ADMIN_PASSWORD (10+ characters) in .env: demo users sign in with it.');
        }

        mt_srand(2026);
        fake()->seed(2026);
        $creator = User::query()->whereHas('role', fn ($q) => $q->where('slug', Role::CREATOR))->orderBy('id')->firstOrFail();
        auth()->setUser($creator);

        $users = app(UserService::class);
        $sales = Department::query()->where('name', 'Sales')->value('id');
        $make = fn (string $name, string $email, string $role, ?int $reportsTo, int $salary, string $designation) => $users->create([
            'name' => $name, 'email' => $email, 'password' => $password, 'role_id' => Role::query()->where('slug', $role)->value('id'),
            'reports_to_id' => $reportsTo, 'department_id' => $sales, 'designation_id' => Designation::query()->where('name', $designation)->value('id'),
            'basic_salary' => $salary, 'security_amount' => 2000, 'holiday_days' => 12, 'shift_start' => '09:00', 'shift_end' => '18:00',
            'joining_date' => now()->subYears(2)->toDateString(), 'is_active' => true, 'phone' => '+92 300 000 00'.mt_rand(10, 99),
        ], $creator);

        $manager = $make('Demo Manager Hamza', 'demo.manager@example.test', 'team-manager', null, 120000, 'Team Manager');
        $leader = $make('Demo Leader Sana', 'demo.leader@example.test', 'team-leader', $manager->id, 90000, 'Team Leader');
        $agents = collect([
            $make('Demo Agent Bilal', 'demo.agent1@example.test', 'agent', $leader->id, 52000, 'Agent'),
            $make('Demo Agent Ayesha', 'demo.agent2@example.test', 'agent', $leader->id, 55000, 'Agent'),
            $make('Demo Agent Usman', 'demo.agent3@example.test', 'agent', $manager->id, 50000, 'Agent'),
        ]);
        $make('Demo Viewer Zoya', 'demo.viewer@example.test', 'read-only', $manager->id, 40000, 'Agent');

        ExchangeRate::query()->create(['currency_code' => 'PKR', 'rate_to_gbp' => '0.00280000', 'effective_date' => now()->subMonths(8)->toDateString(), 'note' => 'Demo rate', 'set_by' => $creator->id]);
        ExchangeRate::query()->create(['currency_code' => 'USD', 'rate_to_gbp' => '0.79000000', 'effective_date' => now()->subMonths(8)->toDateString(), 'note' => 'Demo rate', 'set_by' => $creator->id]);

        $suppliers = collect([
            Supplier::query()->create(['name' => 'Demo Skyline Consolidators', 'billing_currency' => 'GBP', 'contact_person' => 'Demo Contact', 'email' => 'skyline@example.test']),
            Supplier::query()->create(['name' => 'Demo Karachi Fares', 'billing_currency' => 'PKR', 'email' => 'karachi@example.test']),
            Supplier::query()->create(['name' => 'Demo Global Tickets', 'billing_currency' => 'USD', 'email' => 'global@example.test']),
        ]);
        $airlines = collect([['PK', 'Pakistan International'], ['EK', 'Emirates'], ['QR', 'Qatar Airways'], ['TK', 'Turkish Airlines'], ['BA', 'British Airways']])
            ->map(fn ($a) => Airline::query()->firstOrCreate(['code' => $a[0]], ['name' => $a[1]]));

        $destinations = ['Islamabad (ISB)', 'Lahore (LHE)', 'Karachi (KHI)', 'Dubai (DXB)', 'Jeddah (JED)', 'New York (JFK)', 'Istanbul (IST)'];
        $bookings = app(BookingService::class);
        $stages = [BookingStage::Booking, BookingStage::Booking, BookingStage::Issued, BookingStage::Clear];
        $created = collect();

        foreach (range(1, 40) as $i) {
            $agent = $agents[$i % 3];
            $supplier = $suppliers[$i % 3];
            $fare = (string) (300 + ($i * 37) % 500);
            $passengers = $i % 4 === 0 ? 2 : 1;
            $sale = (int) $fare * $passengers + 25 * $passengers;
            $costGbp = (int) round($sale * 0.8);
            $cost = match ($supplier->billing_currency) {
                'PKR' => (string) round($costGbp / 0.0028),
                'USD' => (string) round($costGbp / 0.79, 2),
                default => (string) $costGbp,
            };
            $full = $i % 5 === 0;
            $received = $full ? $sale : ($i % 3 === 0 ? 0 : (int) round($sale * 0.4));
            $departure = now()->addDays(($i % 9) - 2 + ($i > 20 ? 30 : 0));

            auth()->setUser($agent);
            $booking = $bookings->create([
                'supplier_id' => $supplier->id, 'airline_id' => $airlines[$i % 5]->id,
                'title' => $i % 2 ? 'mr' : 'mrs', 'customer_name' => 'Demo Customer '.$i, 'phone' => '+44 7700 9'.str_pad((string) ($i % 35), 5, '0', STR_PAD_LEFT),
                'email' => 'customer'.($i % 35).'@example.test', 'post_code' => 'E1 '.$i.'AA',
                'departure_airport' => 'London (LHR)', 'destination' => $destinations[$i % 7],
                'departure_date' => $departure->toDateString(), 'flight_type' => $i % 3 ? 'round' : 'one_way',
                'return_date' => $i % 3 ? $departure->copy()->addDays(21)->toDateString() : null,
                'pnr' => 'DM'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'booking_class' => ['economy', 'premium_economy', 'business'][$i % 3],
                'stopover_type' => $i % 2 ? 'direct' : 'with_stop', 'stopover_detail' => $i % 2 ? null : 'Doha, 2h 40m',
                'passengers_count' => $passengers,
                'passengers' => array_map(fn ($n) => ['title' => 'mr', 'first_name' => 'Demo', 'surname' => 'Passenger '.$i.'-'.$n, 'date_of_birth' => '1988-0'.(($n % 9) + 1).'-15', 'fare' => $fare, 'admin_fees' => '25'], range(1, $passengers)),
                'supplier_cost_amount' => $cost, 'supplier_cost_currency' => $supplier->billing_currency,
                'flight_details' => '<p><b>Demo itinerary.</b> Check-in opens 3 hours before departure.</p>',
                'airline_segments' => $airlines[$i % 5]->code.' '.(100 + $i).' LHR-'.substr($destinations[$i % 7], -4, 3)."\nBaggage 2 x 23 kg",
                'payment_method' => ['card_charge', 'payment_link', 'bank_transfer'][$i % 3],
                'payment_source' => ['paypal', 'teya', 'bank_transfer'][$i % 3],
                'payment_type' => $full ? 'full' : 'partial',
                'received_now' => (string) $received,
                'due_date' => $full ? null : now()->addDays(($i % 6) + 1)->toDateString(),
            ], $agent);

            // Spread bookings over the last months so graphs and salary have history.
            $booking->forceFill(['created_at' => now()->subDays(($i * 4) % 150)])->saveQuietly();
            if (! $full && $i % 7 === 0) {
                $booking->forceFill(['due_date' => now()->subDays(2)->toDateString()])->saveQuietly();
            }

            $stage = $stages[$i % 4];
            if ($stage !== BookingStage::Booking) {
                $bookings->moveStage($booking, BookingStage::Issued, $agent);
                if ($stage === BookingStage::Clear) {
                    $bookings->moveStage($booking, BookingStage::Clear, $agent);
                }
            }
            $created->push($booking->fresh());
        }
        auth()->setUser($creator);

        foreach (range(1, 12) as $i) {
            $assignee = $i % 4 === 0 ? null : $agents[$i % 3]->id;
            $inquiry = Inquiry::query()->create([
                'name' => 'Demo Lead '.$i, 'email' => 'lead'.$i.'@example.test', 'phone' => '+44 20 7946 0'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'message' => 'Demo enquiry: '.(1 + $i % 3).' tickets to '.$destinations[$i % 7].' next month.', 'source_url' => 'https://example.test/contact',
                'status' => $assignee ? InquiryStatus::InProgress : InquiryStatus::New, 'assigned_to' => $assignee, 'assigned_at' => $assignee ? now() : null, 'assigned_by' => $assignee ? $leader->id : null,
            ]);
            if ($assignee) {
                FollowUp::query()->create(['inquiry_id' => $inquiry->id, 'type' => FollowUpType::InquiryCall, 'assigned_to' => $assignee, 'created_by' => $leader->id,
                    'scheduled_at' => match ($i % 3) {
                        0 => now()->subHours(3), 1 => now()->addHours(5), default => now()->subDay()
                    },
                    'completed_at' => $i % 3 === 2 ? now()->subHours(20) : null, 'outcome' => $i % 3 === 2 ? 'spoke' : null]);
            }
        }

        foreach ($agents as $agent) {
            AgentTarget::query()->create(['user_id' => $agent->id, 'effective_from' => now()->subMonths(6)->startOfMonth()->toDateString(), 'target_bookings' => 6, 'target_profit_gbp' => '600.00', 'set_by' => $creator->id]);
        }

        $rule = RestrictionRule::query()->create(['name' => 'Missed follow-up', 'default_amount' => 500, 'currency' => 'PKR', 'applies_to' => 'agent', 'description' => 'Demo rule']);
        RestrictionRule::query()->create(['name' => 'Airline change fee', 'default_amount' => 50, 'currency' => 'GBP', 'applies_to' => 'company', 'description' => 'Demo rule']);
        $lastMonth = Carbon::now(company_tz())->subMonthNoOverflow();
        Penalty::query()->create(['applies_to' => 'agent', 'user_id' => $agents[0]->id, 'rule_id' => $rule->id, 'amount' => 500, 'currency' => 'PKR', 'penalty_date' => $lastMonth->copy()->day(10)->toDateString(), 'reason' => 'Demo: two missed calls', 'status' => 'active', 'created_by' => $creator->id]);
        Penalty::query()->create(['applies_to' => 'company', 'booking_id' => $created[2]->id, 'amount' => 45, 'currency' => 'GBP', 'penalty_date' => now()->subDays(5)->toDateString(), 'reason' => 'Demo: name correction fee', 'charged_by' => 'Demo airline', 'status' => 'active', 'created_by' => $creator->id]);

        app(PayrollService::class)->save($agents[0], $lastMonth->year, $lastMonth->month, ['commission' => 5000, 'other_bonus' => 1000], $creator);

        $account = BankAccount::query()->create(['name' => 'Demo main account', 'bank' => 'Demo Bank', 'currency' => 'GBP', 'last4' => '4321']);
        $payment = $created->first(fn (Booking $b) => $b->payments()->exists())?->payments()->first();
        if ($payment) {
            BankStatementLine::query()->create(['bank_account_id' => $account->id, 'line_date' => $payment->paid_at->toDateString(), 'description' => 'PAYOUT '.$payment->booking->invoice_no, 'amount' => $payment->amount_gbp, 'status' => 'unmatched']);
        }
        BankStatementLine::query()->create(['bank_account_id' => $account->id, 'line_date' => now()->subDays(3)->toDateString(), 'description' => 'Unknown transfer DEMO', 'amount' => '75.00', 'status' => 'unmatched']);

        auth()->logout();
        $this->command?->info('Demo data created. Demo users: demo.manager@, demo.leader@, demo.agent1-3@, demo.viewer@example.test (password = ADMIN_PASSWORD).');
    }
}
