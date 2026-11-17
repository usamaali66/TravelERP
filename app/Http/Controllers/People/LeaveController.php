<?php

namespace App\Http\Controllers\People;

use App\Enums\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Models\Leave;
use App\Models\User;
use App\Services\Leave\LeaveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeaveController extends Controller
{
    public function __construct(private readonly LeaveService $leaves) {}

    public function index(Request $request): View
    {
        $user = $this->user();
        $year = (int) $request->query('year', company_today()->year);

        $rows = Leave::query()->visibleTo($user)->with(['user', 'decider'])
            ->when($request->filled('person'), fn (Builder $q) => $q->where('user_id', (int) $request->query('person')))
            ->when(in_array($request->query('status'), array_column(LeaveStatus::cases(), 'value'), true), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->whereYear('from_date', $year)
            ->orderByDesc('from_date')
            ->paginate($this->perPage($request));

        return view('people.leaves.index', [
            'rows' => $rows,
            'year' => $year,
            'balance' => $this->leaves->balance($user->id, $year),
            'people' => $this->people($user),
            'approval' => (bool) setting('leave_requires_approval'),
        ]);
    }

    public function create(): View
    {
        return view('people.leaves.form', ['leave' => new Leave(['user_id' => $this->user()->id]), 'people' => $this->people($this->user())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $person = $this->person((int) ($data['user_id'] ?? $this->user()->id));
        $leave = $this->leaves->apply($person, $data['from_date'], $data['to_date'], $data['reason'] ?? null, $this->user());

        $message = $leave->days_total.' '.str('day')->plural($leave->days_total).' booked';
        if ($leave->unpaid_days > 0) {
            $message .= ' ('.$leave->unpaid_days.' unpaid)';
        }

        return redirect()->route('people.leaves.index')->with('toast', ['type' => 'success', 'message' => $message])->with('leave_added', $leave->id);
    }

    public function edit(int $id): View
    {
        $leave = $this->find($id);

        return view('people.leaves.form', ['leave' => $leave, 'people' => $this->people($this->user())]);
    }

    /**
     * Changing the dates gives the old days back and books the new range.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $leave = $this->find($id);
        $data = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($leave, $data): void {
            $person = $leave->user;
            $this->leaves->delete($leave);
            $this->leaves->apply($person, $data['from_date'], $data['to_date'], $data['reason'] ?? null, $this->user());
        });

        return $this->done('people.leaves.index', 'Leave updated');
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $leave = $this->find($id);

        if (! $this->user()->scopeFor('leave')->reachesOthers() || $leave->user_id === $this->user()->id) {
            $this->deny();
        }

        $data = $request->validate(['status' => ['required', Rule::in([LeaveStatus::Approved->value, LeaveStatus::Rejected->value])]]);
        $this->leaves->decide($leave, LeaveStatus::from($data['status']), $this->user());

        return back()->with('toast', ['type' => 'success', 'message' => 'Leave '.strtolower(LeaveStatus::from($data['status'])->label())]);
    }

    public function delete(int $id): View
    {
        $leave = $this->find($id);

        return view('crud.delete', [
            'routeBase' => 'people.leaves', 'singular' => 'Leave', 'plural' => 'Leaves', 'titleAttribute' => 'id',
            'record' => $leave, 'blocked' => null,
            'summary' => ['Person' => (string) $leave->user?->name, 'Dates' => fmt_date($leave->from_date).' – '.fmt_date($leave->to_date), 'Days' => (string) $leave->days_total, 'What happens' => 'The days go back to the balance.'],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->leaves->delete($this->find($id));

        return $this->done('people.leaves.index', 'Leave deleted, days returned');
    }

    private function find(int $id): Leave
    {
        $leave = Leave::query()->with('user')->findOrFail($id);

        if (! $leave->isVisibleTo($this->user())) {
            $this->deny();
        }

        return $leave;
    }

    /**
     * Leave for someone else needs scope team / all.
     */
    private function person(int $id): User
    {
        $person = User::query()->findOrFail($id);

        if (! $person->is($this->user()) && ! $person->isVisibleTo($this->user(), 'leave')) {
            $this->deny();
        }

        return $person;
    }

    /**
     * @return Collection<int, string>
     */
    private function people(User $user): Collection
    {
        return $user->scopeFor('leave')->reachesOthers()
            ? User::query()->active()->visibleTo($user, 'leave')->orderBy('name')->pluck('name', 'id')
            : collect([$user->id => $user->name]);
    }
}
