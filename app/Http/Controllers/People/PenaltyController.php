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
use App\Services\Documents\DocumentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * All penalties for agents and for the company. Added, changed and cancelled by the Creator (by default).
 * Agent penalties are picked up by that month's salary slip; company penalties never touch salary.
 */
class PenaltyController extends Controller
{
    public function __construct(private readonly DocumentService $documents) {}

    public function index(Request $request): View
    {
        $user = $this->user();
        $all = $user->scopeFor('restriction') === DataScope::All;

        $rows = Penalty::query()->with(['user', 'rule', 'booking', 'salary'])
            ->when(! $all, fn (Builder $q) => $q->visibleTo($user))
            ->when(in_array($request->query('applies_to'), ['agent', 'company'], true), fn (Builder $q) => $q->where('applies_to', $request->query('applies_to')))
            ->when(in_array($request->query('status'), ['active', 'cancelled'], true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->filled('person'), fn (Builder $q) => $q->where('user_id', (int) $request->query('person')))
            ->orderByDesc('penalty_date')->orderByDesc('id')
            ->paginate($this->perPage($request));

        return view('people.penalties.index', [
            'rows' => $rows,
            'rules' => RestrictionRule::query()->where('is_active', true)->orderBy('name')->get(),
            'people' => $user->scopeFor('restriction')->reachesOthers() ? User::query()->visibleTo($user, 'restriction')->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new Penalty([
            'applies_to' => PenaltyTarget::tryFrom((string) $request->query('applies_to')) ?? PenaltyTarget::Agent,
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

        if ($data['applies_to'] === PenaltyTarget::Company->value) {
            $data['user_id'] = null;
        }
        unset($data['evidence']);

        return $data;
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

    private function form(Penalty $penalty): View
    {
        return view('people.penalties.form', [
            'penalty' => $penalty,
            'rules' => RestrictionRule::query()->where('is_active', true)->orderBy('name')->get(),
            'agents' => User::query()->active()->visibleTo($this->user(), 'restriction')->orderBy('name')->pluck('name', 'id'),
            'bookings' => Booking::query()->latest()->limit(300)->get()->mapWithKeys(fn (Booking $b) => [$b->id => $b->invoice_no.' · '.$b->customer_name]),
            'currencies' => Currency::codes(),
        ]);
    }
}
