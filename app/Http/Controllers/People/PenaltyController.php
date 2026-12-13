<?php

namespace App\Http\Controllers\People;

use App\Enums\DataScope;
use App\Enums\PenaltyStatus;
use App\Enums\PenaltyTarget;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\Penalty;
use App\Models\RestrictionRule;
use App\Models\User;
use App\Services\Access\ScopeResolver;
use App\Services\Documents\DocumentService;
use App\Services\Notifications\DiscordAlerts;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * All penalties for agents and for the company. Added, changed and cancelled by the Creator (by default);
 * a Team Manager adds fines for the people in their team.
 * Agent penalties are picked up by that month's salary slip; company penalties never touch salary.
 */
class PenaltyController extends Controller
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly DiscordAlerts $discord,
        private readonly ScopeResolver $scopes,
    ) {}

    public function index(Request $request): View
    {
        $user = $this->user();
        $all = $user->scopeFor('restriction') === DataScope::All;

        $rows = Penalty::query()->with(['user', 'rule', 'booking', 'salary', 'relievedBy'])
            ->when(! $all, fn (Builder $q) => $q->visibleTo($user))
            ->when(in_array($request->query('applies_to'), ['agent', 'company'], true), fn (Builder $q) => $q->where('applies_to', $request->query('applies_to')))
            ->when(in_array($request->query('status'), ['active', 'relieved', 'cancelled'], true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->filled('person'), fn (Builder $q) => $q->where('user_id', (int) $request->query('person')))
            ->orderByDesc('penalty_date')->orderByDesc('id')
            ->paginate($this->perPage($request));

        return view('people.penalties.index', [
            'rows' => $rows,
            'rules' => RestrictionRule::query()->where('is_active', true)->orderBy('name')->get(),
            'people' => $user->scopeFor('restriction')->reachesOthers() ? User::query()->visibleTo($user, 'restriction')->orderBy('name')->pluck('name', 'id') : collect(),
            'companyAllowed' => $all,
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new Penalty([
            'applies_to' => $this->companyAllowed() ? (PenaltyTarget::tryFrom((string) $request->query('applies_to')) ?? PenaltyTarget::Agent) : PenaltyTarget::Agent,
            'penalty_date' => company_today(),
            'currency' => 'PKR',
            'rule_id' => $request->integer('rule') ?: null,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $penalty = Penalty::query()->create([...$data, 'status' => PenaltyStatus::Active, 'created_by' => $this->user()->id]);
        $this->attachEvidence($request, $penalty);
        $this->discord->fine($penalty);

        return redirect()->route('people.penalties.index')->with('toast', ['type' => 'success', 'message' => 'Penalty added'])->with('penalty_added', $penalty->id);
    }

    public function edit(int $id): View
    {
        return $this->form($this->find($id));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $penalty = $this->find($id);

        if ($penalty->taken_in_salary_id !== null) {
            return back()->with('toast', ['type' => 'error', 'message' => 'This penalty is on a saved salary slip. Delete the slip first to change it.']);
        }

        $penalty->update($this->validated($request));
        $this->attachEvidence($request, $penalty);

        return $this->done('people.penalties.index', 'Penalty updated');
    }

    /**
     * Cancelling keeps the record and removes it from salary.
     */
    public function cancel(int $id): RedirectResponse
    {
        $penalty = $this->find($id);

        if ($penalty->taken_in_salary_id !== null) {
            return back()->with('toast', ['type' => 'error', 'message' => 'This penalty is on a saved salary slip. Delete the slip first to cancel it.']);
        }

        $penalty->update(['status' => PenaltyStatus::Cancelled]);

        return back()->with('toast', ['type' => 'success', 'message' => 'Penalty cancelled']);
    }

    /**
     * Relief form: the admin waives all or part of a fine (saved as relieved when fully waived).
     */
    public function relief(Request $request, int $id): View|RedirectResponse
    {
        $penalty = $this->find($id);
        if ($blocked = $this->reliefBlocker($penalty)) {
            return redirect()->route('people.penalties.index')->with('toast', ['type' => 'error', 'message' => $blocked]);
        }

        return view('people.penalties.relief', ['penalty' => $penalty->load(['user', 'rule', 'relievedBy']), 'back' => $this->safeBack($request)]);
    }

    public function saveRelief(Request $request, int $id): RedirectResponse
    {
        $penalty = $this->find($id);
        if ($blocked = $this->reliefBlocker($penalty)) {
            return back()->with('toast', ['type' => 'error', 'message' => $blocked]);
        }

        $data = $request->validate([
            'relief_amount' => ['required', 'numeric', 'min:0', 'lte:'.$penalty->amount],
            'relief_reason' => ['nullable', 'required_unless:relief_amount,0', 'string', 'max:500'],
        ], [
            'relief_amount.lte' => 'Relief cannot be more than the fine ('.money($penalty->amount, $penalty->currency, 0).').',
            'relief_reason.required_unless' => 'Say why the relief is given.',
        ]);

        $amount = Money::round($data['relief_amount']);
        $none = Money::isZero($amount);
        $penalty->update([
            'relief_amount' => $amount,
            'relief_reason' => $none ? null : $data['relief_reason'],
            'relieved_by' => $none ? null : $this->user()->id,
            'relieved_at' => $none ? null : now(),
            'status' => ! $none && Money::equals($amount, $penalty->amount) ? PenaltyStatus::Relieved : PenaltyStatus::Active,
        ]);

        $message = $none ? 'Relief removed' : (Money::equals($amount, $penalty->amount) ? 'Fine relieved in full' : 'Relief of '.money($amount, $penalty->currency, 0).' given');

        return redirect()->to($this->safeBack($request))->with('toast', ['type' => 'success', 'message' => $message]);
    }

    private function reliefBlocker(Penalty $penalty): ?string
    {
        return match (true) {
            $penalty->applies_to === PenaltyTarget::Company => 'Relief applies to agent fines, which are deducted from salary. A company penalty is a booking fee.',
            $penalty->status === PenaltyStatus::Cancelled => 'A cancelled penalty cannot be relieved.',
            $penalty->taken_in_salary_id !== null => 'This penalty is on a saved salary slip. Delete the slip first to change its relief.',
            default => null,
        };
    }

    /**
     * Where to return after the relief form: a page of this portal (e.g. the salary slip being generated), else the fines list.
     */
    private function safeBack(Request $request): string
    {
        $back = (string) $request->input('back', '');

        return str_starts_with($back, url('/').'/') ? $back : route('people.penalties.index');
    }

    public function delete(int $id): View
    {
        $penalty = $this->find($id);

        return view('crud.delete', [
            'routeBase' => 'people.penalties', 'singular' => 'Penalty', 'plural' => 'Restrictions and fines', 'titleAttribute' => 'id',
            'record' => $penalty,
            'blocked' => $penalty->taken_in_salary_id ? 'This penalty is on a saved salary slip. Delete the slip first.' : null,
            'summary' => ['Applies to' => $penalty->applies_to->label().($penalty->user ? ' · '.$penalty->user->name : ''), 'Amount' => money($penalty->amount, $penalty->currency), 'Date' => fmt_date($penalty->penalty_date), 'Reason' => (string) $penalty->reason],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $penalty = $this->find($id);

        if ($penalty->taken_in_salary_id !== null) {
            return redirect()->route('people.penalties.delete', $penalty->id)->with('toast', ['type' => 'error', 'message' => 'Delete the salary slip first.']);
        }

        $penalty->delete();

        return $this->done('people.penalties.index', 'Penalty deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'applies_to' => ['required', Rule::enum(PenaltyTarget::class)],
            'user_id' => ['nullable', 'required_if:applies_to,agent', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'rule_id' => ['nullable', 'integer', Rule::exists('restriction_rules', 'id')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'currency' => ['required', Rule::in(Currency::codes())],
            'penalty_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
            'booking_id' => ['nullable', 'required_if:applies_to,company', 'integer', Rule::exists('bookings', 'id')],
            'charged_by' => ['nullable', 'string', 'max:150'],
            'evidence' => ['nullable', ...DocumentService::fileRules()],
        ], ['booking_id.required_if' => 'A company penalty is a fee on a booking: choose the booking.', 'user_id.required_if' => 'Choose the agent.']);

        $this->checkReach($data);

        if ($data['applies_to'] === PenaltyTarget::Company->value) {
            $data['user_id'] = null;
        }
        unset($data['evidence']);

        return $data;
    }

    /**
     * A manager (scope team) fines only people in their team, not themselves; a company penalty needs scope "all".
     *
     * @param  array<string, mixed>  $data
     */
    private function checkReach(array $data): void
    {
        $user = $this->user();
        if ($user->scopeFor('restriction') === DataScope::All) {
            return;
        }

        $personId = (int) ($data['user_id'] ?? 0);
        if ($data['applies_to'] !== PenaltyTarget::Agent->value || $personId === $user->id || ! $this->scopes->covers($user, 'restriction', $personId)) {
            $this->deny();
        }
    }

    private function attachEvidence(Request $request, Penalty $penalty): void
    {
        if ($request->hasFile('evidence')) {
            $this->documents->upload($penalty, $request->file('evidence'), 'penalty_evidence', $this->user());
        }
    }

    private function find(int $id): Penalty
    {
        $penalty = Penalty::query()->findOrFail($id);
        $user = $this->user();

        $visible = $penalty->user_id === null ? $user->scopeFor('restriction') === DataScope::All : $penalty->isVisibleTo($user);
        if (! $visible) {
            $this->deny();
        }

        return $penalty;
    }

    /**
     * Company penalties and fines for anyone are for people whose fines scope is "all" (the Creator by default).
     */
    private function companyAllowed(): bool
    {
        return $this->user()->scopeFor('restriction') === DataScope::All;
    }

    private function form(Penalty $penalty): View
    {
        return view('people.penalties.form', [
            'penalty' => $penalty,
            'rules' => RestrictionRule::query()->where('is_active', true)->orderBy('name')->get(),
            'agents' => User::query()->active()->visibleTo($this->user(), 'restriction')
                ->when(! $this->companyAllowed(), fn (Builder $q) => $q->whereKeyNot($this->user()->id))
                ->orderBy('name')->pluck('name', 'id'),
            'companyAllowed' => $this->companyAllowed(),
            'bookings' => ! $this->companyAllowed() ? collect() : Booking::query()->latest()->limit(300)->get()->mapWithKeys(fn (Booking $b) => [$b->id => $b->invoice_no.' · '.$b->customer_name]),
            'currencies' => Currency::codes(),
        ]);
    }
}
