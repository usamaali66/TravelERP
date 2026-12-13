<?php

namespace App\Http\Controllers\Sales;

use App\Enums\DataScope;
use App\Http\Controllers\Controller;
use App\Models\AgentTarget;
use App\Models\User;
use App\Services\Access\ScopeResolver;
use App\Services\Performance\PerformanceService;
use App\Services\Performance\TargetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Targets. The Creator sets them for anyone and a Team Manager for the people in their team (not for themselves);
 * a change adds a new row so history is kept and earlier months are judged against the target in force then.
 */
class TargetController extends Controller
{
    public function __construct(
        private readonly TargetService $targets,
        private readonly PerformanceService $performance,
        private readonly ScopeResolver $scopes,
    ) {}

    public function index(): View
    {
        $user = $this->user();
        $ids = $this->scopes->userIds($user, 'target');
        $agents = $this->performance->agents($user)->when($ids !== null, fn ($c) => $c->whereIn('id', $ids));

        return view('sales.targets.index', [
            'rows' => $agents->map(fn (User $agent) => ['agent' => $agent, 'progress' => $this->targets->progress($agent)]),
            'history' => AgentTarget::query()->with(['user', 'setter'])
                ->when($ids !== null, fn ($q) => $q->whereIn('user_id', $ids))
                ->orderByDesc('effective_from')->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('sales.targets.create', [
            'agents' => $this->performance->agents($this->user())
                ->when(! $this->setsAnyTarget(), fn ($agents) => $agents->reject(fn (User $agent) => $agent->is($this->user())))
                ->pluck('name', 'id'),
            'selected' => $request->integer('agent') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'effective_from' => ['required', 'date_format:Y-m'],
            'target_bookings' => ['nullable', 'required_without:target_profit_gbp', 'integer', 'min:0', 'max:100000'],
            'target_profit_gbp' => ['nullable', 'required_without:target_bookings', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $personId = (int) $data['user_id'];
        if (! $this->scopes->covers($this->user(), 'target', $personId) || ($personId === $this->user()->id && ! $this->setsAnyTarget())) {
            $this->deny();
        }

        AgentTarget::query()->create([
            'user_id' => $data['user_id'],
            'effective_from' => $data['effective_from'].'-01',
            'target_bookings' => $data['target_bookings'] ?? null,
            'target_profit_gbp' => $data['target_profit_gbp'] ?? null,
            'set_by' => $this->user()->id,
        ]);

        return $this->done('sales.targets.index', 'Target saved');
    }

    /**
     * Whoever sets targets with scope "all" (the Creator by default) may also set their own.
     */
    private function setsAnyTarget(): bool
    {
        return $this->user()->scopeFor('target') === DataScope::All;
    }
}
