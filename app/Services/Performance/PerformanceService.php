<?php

namespace App\Services\Performance;

use App\Enums\FollowUpStatus;
use App\Models\AgentTarget;
use App\Models\Booking;
use App\Models\FollowUp;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\Access\ScopeResolver;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The performance board and graphs. An agent only ever sees their own numbers;
 * team scope sees the team, all scope sees every agent.
 */
class PerformanceService
{
    public const PERIODS = [
        'today' => 'Today',
        'week' => 'This week',
        'month' => 'This month',
        'last_month' => 'Last month',
        '6months' => 'Last 6 months',
        'year' => 'Last 12 months',
        'custom' => 'Custom dates',
    ];

    public const METRICS = [
        'profit' => 'Profit (GBP)',
        'sale' => 'Sale price (GBP)',
        'bookings' => 'Bookings',
        'conversion' => 'Conversion rate (%)',
    ];

    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly TargetService $targets,
    ) {}

    /**
     * Agents the user may see on the board (their own row only with scope "own").
     *
     * @return Collection<int, User>
     */
    public function agents(User $user): Collection
    {
        $ids = $this->scopes->userIds($user, 'performance');

        return User::query()
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->where(fn ($q) => $q->whereHas('bookings')->orWhereHas('role', fn ($r) => $r->whereIn('slug', ['agent', 'team-leader', 'team-manager'])))
            ->orderBy('name')
            ->get();
    }

    /**
     * Start and end (UTC instants) of a period in the company time zone.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function range(string $period, ?string $from = null, ?string $to = null): array
    {
        $now = Carbon::now(Settings::timezone());

        [$start, $end] = match ($period) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            '6months' => [$now->copy()->subMonthsNoOverflow(5)->startOfMonth(), $now->copy()->endOfMonth()],
            'year' => [$now->copy()->subMonthsNoOverflow(11)->startOfMonth(), $now->copy()->endOfMonth()],
            'custom' => [
                $from ? Carbon::parse($from, Settings::timezone())->startOfDay() : $now->copy()->startOfMonth(),
                $to ? Carbon::parse($to, Settings::timezone())->endOfDay() : $now->copy()->endOfDay(),
            ],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };

        return [$start->utc(), $end->utc()];
    }

    /**
     * One row per agent with the board figures, sorted, with top / bottom flags.
     *
     * @param  Collection<int, User>  $agents
     * @return list<array<string, mixed>>
     */
    public function board(Collection $agents, Carbon $from, Carbon $to, string $sort = 'profit', string $dir = 'desc'): array
    {
        $rows = $agents->map(fn (User $agent): array => $this->figures($agent, $from, $to))->all();

        usort($rows, function (array $a, array $b) use ($sort, $dir): int {
            $result = is_numeric($a[$sort] ?? null) ? Money::compare($a[$sort], $b[$sort]) : strcmp((string) $a[$sort], (string) $b[$sort]);

            return $dir === 'asc' ? $result : -$result;
        });

        $highlight = max(1, Settings::int('top_performers_count', 3));
        $byProfit = collect($rows)->sortByDesc(fn ($r) => (float) $r['profit'])->pluck('id')->values();
        $count = count($rows);

        foreach ($rows as &$row) {
            $position = $byProfit->search($row['id']);
            $row['rank'] = $position + 1;
            $row['top'] = $count > 1 && $position < min($highlight, intdiv($count + 1, 2));
            $row['bottom'] = $count > $highlight && $position >= $count - $highlight && ! $row['top'];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function figures(User $agent, Carbon $from, Carbon $to): array
    {
        $issued = $this->issued($agent, $from, $to);
        $count = $this->made($agent, $from, $to)->count();
        $sale = (string) (clone $issued)->sum('sale_price');
        $profit = (string) (clone $issued)->sum('profit');
        // Conversion is about inquiries becoming bookings, so it goes by the day the booking was made.
        $converted = Booking::query()->where('created_by', $agent->id)->whereNotNull('inquiry_id')->whereBetween('created_at', [$from, $to])->count();
        $inquiries = Inquiry::query()->where('assigned_to', $agent->id)->whereBetween('created_at', [$from, $to])->count();

        return [
            'id' => $agent->id,
            'name' => $agent->name,
            'inquiries' => $inquiries,
            'bookings' => $count,
            'converted' => $converted,
            'conversion' => $inquiries > 0 ? round($converted / $inquiries * 100, 1) : 0.0,
            'sale' => Money::round($sale),
            'profit' => Money::round($profit),
            'margin' => (float) Money::percent($profit, $sale),
            'followups_done' => FollowUp::query()->where('assigned_to', $agent->id)->whereBetween('completed_at', [$from, $to])->count(),
            'followups_missed' => FollowUp::query()->where('assigned_to', $agent->id)->withStatus(FollowUpStatus::Red)->whereBetween('scheduled_at', [$from, $to])->count(),
        ];
    }

    /**
     * Graph series for one agent: month = one point per day (running total, empty for days still to come),
     * 6 months / year = one per month.
     * The target line uses, for each month, the target in force that month.
     *
     * @return array{labels: list<string>, values: list<?float>, target: list<?float>}
     */
    public function graph(User $agent, string $period, string $metric, ?string $month = null): array
    {
        $zone = Settings::timezone();
        $labels = [];
        $values = [];
        $target = [];

        if ($period === 'month') {
            $start = $month ? Carbon::createFromFormat('Y-m', $month, $zone)->startOfMonth() : Carbon::now($zone)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $inForce = $this->targets->inForce($agent->id, $end);
            $running = '0';
            $runningInquiries = 0;
            $runningConverted = 0;

            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                $from = $day->copy()->startOfDay()->utc();
                $to = $day->copy()->endOfDay()->utc();
                $labels[] = $day->format('d M');
                $target[] = $this->targetFor($inForce, $metric);

                if ($day->isAfter(Carbon::now($zone))) {
                    $values[] = null;

                    continue;
                }

                if ($metric === 'conversion') {
                    $runningInquiries += Inquiry::query()->where('assigned_to', $agent->id)->whereBetween('created_at', [$from, $to])->count();
                    $runningConverted += Booking::query()->where('created_by', $agent->id)->whereNotNull('inquiry_id')->whereBetween('created_at', [$from, $to])->count();
                    $values[] = $runningInquiries > 0 ? round($runningConverted / $runningInquiries * 100, 1) : 0.0;
                } else {
                    $running = Money::add($running, $this->value($agent, $metric, $from, $to));
                    $values[] = (float) Money::round($running);
                }
            }

            return ['labels' => $labels, 'values' => $values, 'target' => $target];
        }

        $months = $period === '6months' ? 6 : 12;
        $first = Carbon::now($zone)->startOfMonth()->subMonthsNoOverflow($months - 1);

        for ($i = 0; $i < $months; $i++) {
            $monthStart = $first->copy()->addMonthsNoOverflow($i);
            $from = $monthStart->copy()->utc();
            $to = $monthStart->copy()->endOfMonth()->utc();
            $labels[] = $monthStart->format('M Y');
            $values[] = $metric === 'conversion' ? $this->figures($agent, $from, $to)['conversion'] : (float) Money::round($this->value($agent, $metric, $from, $to));
            $target[] = $this->targetFor($this->targets->inForce($agent->id, $monthStart->copy()->endOfMonth()), $metric);
        }

        return ['labels' => $labels, 'values' => $values, 'target' => $target];
    }

    /**
     * The agent's files issued in the period (Issued, or Clear since), the same rule the targets use.
     *
     * @return Builder<Booking>
     */
    private function issued(User $agent, Carbon $from, Carbon $to): Builder
    {
        return Booking::query()->where('created_by', $agent->id)->issuedOrClear()->whereBetween('issued_at', [$from, $to]);
    }

    /**
     * The agent's bookings made in the period that are Issued or Clear: the bookings count, as the targets use it.
     *
     * @return Builder<Booking>
     */
    private function made(User $agent, Carbon $from, Carbon $to): Builder
    {
        return Booking::query()->where('created_by', $agent->id)->issuedOrClear()->whereBetween('created_at', [$from, $to]);
    }

    private function value(User $agent, string $metric, Carbon $from, Carbon $to): string
    {
        $query = $this->issued($agent, $from, $to);

        return match ($metric) {
            'bookings' => (string) $this->made($agent, $from, $to)->count(),
            'sale' => (string) $query->sum('sale_price'),
            default => (string) $query->sum('profit'),
        };
    }

    private function targetFor(?AgentTarget $target, string $metric): ?float
    {
        return match ($metric) {
            'profit' => $target?->target_profit_gbp !== null ? (float) $target->target_profit_gbp : null,
            'bookings' => $target?->target_bookings !== null ? (float) $target->target_bookings : null,
            default => null,
        };
    }
}
