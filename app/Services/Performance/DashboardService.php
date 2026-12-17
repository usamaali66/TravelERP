<?php

namespace App\Services\Performance;

use App\Enums\BookingStage;
use App\Enums\FollowUpStatus;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Department;
use App\Models\Designation;
use App\Models\FollowUp;
use App\Models\Role;
use App\Models\User;
use App\Support\Lookup;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Everything the dashboard shows, always inside the signed-in user's data scope.
 * To add a widget: add a method here, call it from DashboardController and render it in dashboard/index.
 */
class DashboardService
{
    public function __construct(private readonly TargetService $targets) {}

    /**
     * Sales and profit this month against the previous month.
     *
     * @return array<string, mixed>
     */
    public function sales(User $user): array
    {
        [$from, $to] = $this->month(0);
        [$previousFrom, $previousTo] = $this->month(1);

        $current = $this->scoped($user)->whereBetween('issued_at', [$from, $to])->issuedOrClear();
        $previous = $this->scoped($user)->whereBetween('issued_at', [$previousFrom, $previousTo])->issuedOrClear();

        $sale = (string) (clone $current)->sum('sale_price');
        $profit = (string) (clone $current)->sum('profit');
        $count = (clone $current)->count();
        $booked = $this->scoped($user)->whereBetween('created_at', [$from, $to])->issuedOrClear()->count();
        $previousSale = (string) (clone $previous)->sum('sale_price');

        return [
            'sale' => Money::round($sale),
            'profit' => Money::round($profit),
            'count' => $booked,
            'margin' => Money::percent($profit, $sale),
            'average_profit' => $count > 0 ? Money::round(Money::div($profit, (string) $count)) : '0.00',
            'change' => $this->change($sale, $previousSale),
            'previous_sale' => Money::round($previousSale),
        ];
    }

    /**
     * Daily profit this month and last month, for the trend chart, plus the mini bars.
     *
     * @return array{labels: list<string>, current: list<float>, previous: list<?float>}
     */
    public function trend(User $user): array
    {
        $zone = Settings::timezone();
        $start = Carbon::now($zone)->startOfMonth();
        $days = $start->daysInMonth;
        $today = (int) Carbon::now($zone)->day;

        $previousStart = $start->copy()->subMonthNoOverflow();
        $current = $this->dailyProfit($user, $start);
        $previous = $this->dailyProfit($user, $previousStart);

        $labels = [];
        $currentSeries = [];
        $previousSeries = [];
        for ($day = 1; $day <= $days; $day++) {
            $labels[] = $start->copy()->day($day)->format('d M');
            if ($day <= $today) {
                $currentSeries[] = (float) ($current[$day] ?? 0);
            }
            $previousSeries[] = $day <= $previousStart->daysInMonth ? (float) ($previous[$day] ?? 0) : null;
        }

        return ['labels' => $labels, 'current' => $currentSeries, 'previous' => $previousSeries];
    }

    /**
     * The four small tiles: bookings, customers, returning customers, average profit.
     *
     * @return array<string, array{value: string|int|float, change: ?array{value: float, up: bool}}>
     */
    public function tiles(User $user): array
    {
        [$from, $to] = $this->month(0);
        [$previousFrom, $previousTo] = $this->month(1);

        $now = $this->scoped($user)->whereBetween('issued_at', [$from, $to])->issuedOrClear();
        $before = $this->scoped($user)->whereBetween('issued_at', [$previousFrom, $previousTo])->issuedOrClear();

        $returning = $this->returningShare($user, $from, $to);
        $returningBefore = $this->returningShare($user, $previousFrom, $previousTo);

        $countNow = (clone $now)->count();
        $countBefore = (clone $before)->count();
        $bookedNow = $this->scoped($user)->whereBetween('created_at', [$from, $to])->issuedOrClear();
        $bookedBefore = $this->scoped($user)->whereBetween('created_at', [$previousFrom, $previousTo])->issuedOrClear();
        $madeNow = (clone $bookedNow)->count();
        $madeBefore = (clone $bookedBefore)->count();
        $customers = (clone $bookedNow)->whereNotNull('customer_id')->distinct()->count('customer_id');
        $customersBefore = (clone $bookedBefore)->whereNotNull('customer_id')->distinct()->count('customer_id');
        $averageNow = $countNow > 0 ? (float) Money::round(Money::div((string) (clone $now)->sum('profit'), (string) $countNow)) : 0.0;
        $averageBefore = $countBefore > 0 ? (float) Money::round(Money::div((string) (clone $before)->sum('profit'), (string) $countBefore)) : 0.0;

        return [
            'bookings' => ['value' => $madeNow, 'change' => $this->change($madeNow, $madeBefore)],
            'customers' => ['value' => $customers, 'change' => $this->change($customers, $customersBefore)],
            'returning' => ['value' => $returning, 'change' => $this->change($returning, $returningBefore)],
            'average_profit' => ['value' => $averageNow, 'change' => $this->change($averageNow, $averageBefore)],
        ];
    }

    /**
     * Booking / Issued / Clear counts with their share of the total (the pipeline card).
     *
     * @return list<array{stage: BookingStage, count: int, percent: float}>
     */
    public function pipeline(User $user): array
    {
        $counts = $this->scoped($user)
            ->selectRaw('stage, count(*) as total')
            ->groupBy('stage')
            ->pluck('total', 'stage');

        $max = max(1, (int) $counts->max());

        return array_map(fn (BookingStage $stage): array => [
            'stage' => $stage,
            'count' => (int) ($counts[$stage->value] ?? 0),
            'percent' => round(((int) ($counts[$stage->value] ?? 0)) / $max * 100, 1),
        ], BookingStage::cases());
    }

    /**
     * Next departures (not Clear), soonest first.
     *
     * @return Collection<int, Booking>
     */
    public function upcomingFlights(User $user, int $limit = 4): Collection
    {
        return $this->scoped($user)
            ->where('stage', '!=', BookingStage::Clear->value)
            ->whereDate('departure_date', '>=', Carbon::today(Settings::timezone())->toDateString())
            ->orderBy('departure_date')
            ->limit($limit)
            ->get();
    }

    /**
     * Flight reminders: the next departures inside the 1 to 3 day window.
     *
     * @return Collection<int, Booking>
     */
    public function flightReminders(User $user, int $limit = 5): Collection
    {
        return $this->scoped($user)->inReminderWindow()->with('creator')->orderBy('departure_date')->limit($limit)->get();
    }

    /**
     * Money received this month by payment source (PayPal, Teya, Bank Transfer ...).
     *
     * @return list<array{key: string, label: string, amount: string, percent: float}>
     */
    public function paymentSources(User $user): array
    {
        [$from, $to] = $this->month(0);

        $totals = BookingPayment::query()
            ->whereHas('booking', fn (Builder $booking) => $booking->visibleTo($user))
            ->whereBetween('paid_at', [$from->copy()->timezone(Settings::timezone())->toDateString(), $to->copy()->timezone(Settings::timezone())->toDateString()])
            ->selectRaw('source, sum(amount_gbp) as total')
            ->groupBy('source')
            ->pluck('total', 'source');

        $sum = (string) $totals->sum();
        $rows = [];

        foreach (Lookup::options('payment_sources') as $key => $label) {
            $amount = (string) ($totals[$key] ?? '0');
            $rows[] = [
                'key' => $key,
                'label' => $label,
                'amount' => Money::round($amount),
                'percent' => (float) Money::percent($amount, $sum, 0),
            ];
        }

        usort($rows, fn (array $a, array $b): int => Money::compare($b['amount'], $a['amount']));

        return $rows;
    }

    /**
     * @return Collection<int, Booking>
     */
    public function recentBookings(User $user, int $limit = 6): Collection
    {
        return $this->scoped($user)->with('creator')->latest()->limit($limit)->get();
    }

    /**
     * Bookings created in one month of the company calendar, newest first.
     *
     * @return array{month: Carbon, bookings: Collection<int, Booking>, total: float, today: int, previous: string, next: ?string, from: string, to: string}
     */
    public function monthBookings(User $user, ?string $month = null): array
    {
        $current = company_today()->startOfMonth();
        $start = $month !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            ? Carbon::createFromFormat('!Y-m', $month, company_tz())
            : $current->copy();
        $end = $start->copy()->endOfMonth();

        $bookings = $this->scoped($user)
            ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->with('creator')
            ->latest()
            ->get();

        return [
            'month' => $start,
            'bookings' => $bookings,
            'total' => (float) $bookings->sum('sale_price'),
            'today' => $bookings->filter(fn (Booking $booking): bool => $booking->created_at->copy()->timezone(company_tz())->isSameDay(company_today()))->count(),
            'previous' => $start->copy()->subMonthNoOverflow()->format('Y-m'),
            'next' => $start->format('Y-m') < $current->format('Y-m') ? $start->copy()->addMonthNoOverflow()->format('Y-m') : null,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
        ];
    }

    /**
     * Most-booked destinations in the last 90 days. The same airport typed in different ways
     * ("Lagos (LOS), Nigeria", "LAGOS(LOS),NIGERIA", "Lagos") is counted once, under its most used spelling.
     *
     * @return list<array{destination: string, count: int}>
     */
    public function topDestinations(User $user, int $limit = 5): array
    {
        $spellings = $this->scoped($user)
            ->where('created_at', '>=', now()->subDays(90))
            ->selectRaw('destination, count(*) as total')
            ->groupBy('destination')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'destination' => trim((string) $row->destination),
                'count' => (int) $row->total,
                'code' => $this->airportCode((string) $row->destination),
                'place' => Str::of((string) $row->destination)->before('(')->before(',')->squish()->lower()->value(),
            ])
            ->filter(fn (array $row): bool => $row['destination'] !== '');

        // A spelling without a code ("Lagos") joins the airport that other spellings give that name.
        $codeByPlace = $spellings->whereNotNull('code')->sortBy('count')->pluck('code', 'place');

        return $spellings
            ->groupBy(fn (array $row): string => $row['code'] ?? $codeByPlace->get($row['place'], $row['place']))
            ->map(fn (Collection $group): array => [
                // Most used spelling; on a tie the one that is not all capitals.
                'destination' => $group->sortBy([
                    fn (array $a, array $b): int => $b['count'] <=> $a['count'],
                    fn (array $a, array $b): int => ($a['destination'] === Str::upper($a['destination'])) <=> ($b['destination'] === Str::upper($b['destination'])),
                ])->first()['destination'],
                'count' => (int) $group->sum('count'),
            ])
            ->sortByDesc('count')
            ->take($limit)
            ->values()
            ->all();
    }

    /** The airport code written in a destination: "(LOS)", "KGL-Kigali" or "Accra ACC". */
    private function airportCode(string $destination): ?string
    {
        foreach (['/\(\s*([A-Za-z]{3})\s*\)/', '/^\s*([A-Z]{3})\s*-/', '/[a-z]\s+([A-Z]{3})\s*(?:\(.*\))?\s*$/'] as $pattern) {
            if (preg_match($pattern, $destination, $found) === 1) {
                return strtoupper($found[1]);
            }
        }

        return null;
    }

    /** Days ahead that count as "upcoming" in the due-date alerts. */
    private const UPCOMING_DAYS = 7;

    /**
     * Due-date alerts (NAV-09): who has to be called for a payment - overdue, due today and due soon.
     * "count" is everything whose date has arrived (overdue and due today).
     *
     * @return array{count: int, groups: list<array{key: string, label: string, tone: string, total: int, bookings: Collection<int, Booking>}>}
     */
    public function dueAlerts(User $user): array
    {
        $today = Carbon::today(Settings::timezone());
        $day = $today->toDateString();
        $query = $this->scoped($user)->awaitingPayment();

        $ranges = [
            ['overdue', 'Overdue', 'danger', (clone $query)->whereDate('due_date', '<', $day)],
            ['today', 'Due today', 'warning', (clone $query)->whereDate('due_date', $day)],
            ['upcoming', 'Next '.self::UPCOMING_DAYS.' days', 'info', (clone $query)->whereDate('due_date', '>', $day)->whereDate('due_date', '<=', $today->copy()->addDays(self::UPCOMING_DAYS)->toDateString())],
        ];

        return [
            'count' => $this->scoped($user)->overdue()->count(),
            'groups' => array_map(fn (array $range): array => [
                'key' => $range[0],
                'label' => $range[1],
                'tone' => $range[2],
                'total' => (clone $range[3])->count(),
                'bookings' => $range[3]->with('creator')->orderBy('due_date')->orderBy('id')->limit(4)->get(),
            ], $ranges),
        ];
    }

    /**
     * Follow-up tags (NAV-08): green / yellow / red counts in the user's scope.
     *
     * @return array<string, int>
     */
    public function followUpTags(User $user): array
    {
        $counts = [];
        foreach (FollowUpStatus::cases() as $status) {
            $counts[$status->value] = FollowUp::query()->visibleTo($user)->withStatus($status)->count();
        }

        return $counts;
    }

    /**
     * Counts of users, roles, departments and designations (NAV-05), only for features the user may View.
     *
     * @return list<array{label: string, value: int, icon: string, url: ?string}>
     */
    public function counts(User $user): array
    {
        $tiles = [];

        if ($user->canDo('user')) {
            $tiles[] = ['label' => 'Users', 'value' => User::query()->visibleTo($user)->count(), 'icon' => 'users', 'url' => route('people.users.index')];
        }
        if ($user->canDo('role')) {
            $tiles[] = ['label' => 'Roles', 'value' => Role::query()->count(), 'icon' => 'shield', 'url' => route('people.roles.index')];
        }
        if ($user->canDo('department')) {
            $tiles[] = ['label' => 'Departments', 'value' => Department::query()->count(), 'icon' => 'building', 'url' => route('people.departments.index')];
        }
        if ($user->canDo('designation')) {
            $tiles[] = ['label' => 'Designations', 'value' => Designation::query()->count(), 'icon' => 'badge', 'url' => route('people.designations.index')];
        }

        return $tiles;
    }

    /**
     * The Creator's all-time figures: every booking in the business, whatever its stage.
     *
     * @return array{sale: string, profit: string, count: int, margin: float|string}
     */
    public function overall(User $user): array
    {
        $all = $this->scoped($user);

        $sale = (string) (clone $all)->sum('sale_price');
        $profit = (string) (clone $all)->sum('profit');

        return [
            'sale' => Money::round($sale),
            'profit' => Money::round($profit),
            'count' => (clone $all)->count(),
            'margin' => Money::percent($profit, $sale),
        ];
    }

    /**
     * The Creator's view of this month: every booking in the business, not one person's target.
     * "Made" counts bookings created this month; "issued" those that already count towards profit and targets.
     *
     * @return array{sales: string, bookings: int, profit: string, issuedSales: string, issuedBookings: int, issuedProfit: string}
     */
    public function business(User $user): array
    {
        [$from, $to] = $this->month(0);

        $made = $this->scoped($user)->whereBetween('created_at', [$from, $to]);
        $issued = $this->scoped($user)->whereBetween('issued_at', [$from, $to])->issuedOrClear();

        return [
            'sales' => Money::round((string) (clone $made)->sum('sale_price')),
            'bookings' => (clone $made)->count(),
            'profit' => Money::round((string) (clone $made)->sum('profit')),
            'issuedSales' => Money::round((string) (clone $issued)->sum('sale_price')),
            'issuedBookings' => (clone $issued)->count(),
            'issuedProfit' => Money::round((string) (clone $issued)->sum('profit')),
        ];
    }

    /**
     * Target progress strip (NAV-07) for the signed-in user.
     *
     * @return array<string, mixed>
     */
    public function target(User $user): array
    {
        return $this->targets->progress($user);
    }

    /**
     * @return Builder<Booking>
     */
    private function scoped(User $user): Builder
    {
        return Booking::query()->visibleTo($user);
    }

    /**
     * Start and end (UTC) of the company-time-zone month, $monthsAgo months back.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function month(int $monthsAgo): array
    {
        $start = Carbon::now(Settings::timezone())->startOfMonth()->subMonthsNoOverflow($monthsAgo);

        return [$start->copy()->utc(), $start->copy()->endOfMonth()->utc()];
    }

    /**
     * Profit per day of a month: [day => profit]. Grouped in PHP so the company time zone is respected
     * on every database driver.
     *
     * @return array<int, string>
     */
    private function dailyProfit(User $user, Carbon $monthStart): array
    {
        $zone = Settings::timezone();
        $rows = $this->scoped($user)
            ->whereBetween('issued_at', [$monthStart->copy()->utc(), $monthStart->copy()->endOfMonth()->utc()])
            ->issuedOrClear()
            ->get(['issued_at', 'profit']);

        $days = [];
        foreach ($rows as $row) {
            $day = (int) $row->issued_at->copy()->timezone($zone)->day;
            $days[$day] = Money::round(Money::add($days[$day] ?? '0', $row->profit));
        }
        // dd($days);

        return $days;
    }

    /**
     * Share (percent) of the period's bookings whose customer had an earlier booking.
     */
    private function returningShare(User $user, Carbon $from, Carbon $to): float
    {
        $period = $this->scoped($user)->whereBetween('issued_at', [$from, $to])->whereNotNull('customer_id')->issuedOrClear();
        $total = (clone $period)->count();

        if ($total === 0) {
            return 0.0;
        }

        $returning = (clone $period)->whereExists(function ($query): void {
            $query->selectRaw('1')
                ->from('bookings as earlier')
                ->whereColumn('earlier.customer_id', 'bookings.customer_id')
                ->whereColumn('earlier.id', '<', 'bookings.id')
                ->whereNull('earlier.deleted_at');
        })->count();

        return round($returning / $total * 100, 1);
    }

    /**
     * Percentage change against the previous period, or null when there is nothing to compare with.
     *
     * @return array{value: float, up: bool}|null
     */
    private function change(mixed $current, mixed $previous): ?array
    {
        if (Money::isZero($previous)) {
            return null;
        }

        $percent = (float) Money::percent(Money::sub($current, $previous), $previous);

        return ['value' => abs($percent), 'up' => $percent >= 0];
    }
}
