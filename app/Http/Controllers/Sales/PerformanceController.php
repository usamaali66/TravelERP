<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\AgentTarget;
use App\Models\Booking;
use App\Models\User;
use App\Services\Access\ScopeResolver;
use App\Services\Performance\PerformanceService;
use App\Services\Performance\TargetService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Performance board, graphs and conversions. An agent sees only their own row and graphs.
 */
class PerformanceController extends Controller
{
    public function __construct(
        private readonly PerformanceService $performance,
        private readonly TargetService $targets,
        private readonly ScopeResolver $scopes,
    ) {}

    public function index(Request $request): View
    {
        $user = $this->user();
        $period = array_key_exists((string) $request->query('period'), PerformanceService::PERIODS) ? (string) $request->query('period') : 'month';
        [$from, $to] = $this->performance->range($period, $request->query('from'), $request->query('to'));
        $sortable = ['name', 'inquiries', 'bookings', 'conversion', 'sale', 'profit', 'margin', 'followups_done', 'followups_missed'];
        $sort = in_array($request->query('sort'), $sortable, true) ? (string) $request->query('sort') : 'profit';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $agents = $this->performance->agents($user);
        $rows = $this->performance->board($agents, $from, $to, $sort, $dir);
        $selected = $this->selectedAgent($request, $agents, $user);

        return view('sales.performance.index', [
            'rows' => $rows,
            'period' => $period,
            'periods' => PerformanceService::PERIODS,
            'metrics' => PerformanceService::METRICS,
            'agents' => $agents,
            'selected' => $selected,
            'graph' => $selected ? $this->performance->graph($selected, 'month', 'profit') : null,
            'onlySelf' => ! $user->scopeFor('performance')->reachesOthers(),
            'totals' => [
                'bookings' => array_sum(array_column($rows, 'bookings')),
                'profit' => Money::round(Money::add(...array_column($rows, 'profit') ?: ['0'])),
            ],
        ]);
    }

    /**
     * GET /performance/graph?agent=&period=month|6months|year&metric=&compare[]=
     */
    public function graph(Request $request): JsonResponse
    {
        $user = $this->user();
        $data = $request->validate([
            'agent' => ['nullable', 'integer'],
            'period' => ['nullable', 'in:month,6months,year'],
            'metric' => ['nullable', 'in:'.implode(',', array_keys(PerformanceService::METRICS))],
            'month' => ['nullable', 'date_format:Y-m'],
            'compare' => ['nullable', 'array', 'max:5'],
            'compare.*' => ['integer'],
        ]);

        $agentIds = array_values(array_unique(array_filter([(int) ($data['agent'] ?? $user->id), ...array_map('intval', $data['compare'] ?? [])])));
        $series = [];
        $labels = [];
        $target = [];

        foreach ($agentIds as $index => $agentId) {
            if (! $this->scopes->covers($user, 'performance', $agentId)) {
                $this->deny();
            }

            $agent = User::query()->findOrFail($agentId);
            $graph = $this->performance->graph($agent, $data['period'] ?? 'month', $data['metric'] ?? 'profit', $data['month'] ?? null);
            $labels = $graph['labels'];
            $series[] = ['label' => $agent->name, 'data' => $graph['values'], 'tone' => ['primary', 'sky', 'muted', 'danger', 'warning'][$index % 5], 'fill' => $index === 0];

            if ($index === 0) {
                $target = $graph['target'];
            }
        }

        if (count($agentIds) === 1 && array_filter($target, fn ($v) => $v !== null) !== []) {
            $series[] = ['label' => 'Target', 'data' => $target, 'tone' => 'target'];
        }

        return response()->json(['labels' => $labels, 'datasets' => $series]);
    }

    /**
     * One agent: graphs, target history and their bookings in scope.
     */
    public function agent(int $id): View
    {
        $user = $this->user();

        if (! $this->scopes->covers($user, 'performance', $id)) {
            $this->deny();
        }

        $agent = User::query()->findOrFail($id);
        [$from, $to] = $this->performance->range('month');

        return view('sales.performance.agent', [
            'agent' => $agent,
            'figures' => $this->performance->figures($agent, $from, $to),
            'graph' => $this->performance->graph($agent, 'month', 'profit'),
            'metrics' => PerformanceService::METRICS,
            'progress' => $this->targets->progress($agent),
            'history' => AgentTarget::query()->where('user_id', $agent->id)->with('setter')->orderByDesc('effective_from')->orderByDesc('id')->get(),
            'bookings' => $user->canDo('booking') ? Booking::query()->visibleTo($user)->where('created_by', $agent->id)->latest()->limit(10)->get() : collect(),
        ]);
    }

    private function selectedAgent(Request $request, $agents, User $user): ?User
    {
        $id = (int) $request->query('agent', $user->id);

        return $agents->firstWhere('id', $id) ?? $agents->firstWhere('id', $user->id) ?? $agents->first();
    }
}
