<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\Salary;
use App\Models\User;
use App\Services\Payroll\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Salary slips (Creator). Choose employee and month → Preview (editable inputs) → Save.
 * Saved slips are immutable; deleting one reverses its effects so it can be generated again.
 */
class SalaryController extends Controller
{
    public function __construct(private readonly PayrollService $payroll) {}

    public function index(Request $request): View
    {
        $rows = Salary::query()->with('user')
            ->whereHas('user', fn ($q) => $q->withTrashed()->visibleTo($this->user(), 'salary'))
            ->when($request->filled('person'), fn (Builder $q) => $q->where('user_id', (int) $request->query('person')))
            ->when($request->filled('year'), fn (Builder $q) => $q->where('year', (int) $request->query('year')))
            ->orderByDesc('year')->orderByDesc('month')->orderBy('user_id')
            ->paginate($this->perPage($request));

        return view('people.salaries.index', [
            'rows' => $rows,
            'people' => User::query()->visibleTo($this->user(), 'salary')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request): View
    {
        $people = User::query()->active()->visibleTo($this->user(), 'salary')->orderBy('name')->pluck('name', 'id');
        $month = (string) $request->query('month', company_today()->subMonthNoOverflow()->format('Y-m'));
        $person = $request->filled('user') ? $this->person((int) $request->query('user')) : null;

        return view('people.salaries.create', [
            'people' => $people,
            'month' => $month,
            'person' => $person,
            'typed' => [],
            'preview' => $person ? $this->payroll->preview($person, ...$this->period($month)) : null,
            'exists' => $person ? Salary::query()->where(['user_id' => $person->id, 'year' => $this->period($month)[0], 'month' => $this->period($month)[1]])->first() : null,
        ]);
    }

    /**
     * Recompute the preview with the values the admin typed.
     */
    public function preview(Request $request): View
    {
        $data = $this->validated($request);
        $person = $this->person((int) $data['user_id']);
        [$year, $month] = $this->period($data['month']);

        return view('people.salaries.create', [
            'people' => User::query()->active()->visibleTo($this->user(), 'salary')->orderBy('name')->pluck('name', 'id'),
            'month' => $data['month'],
            'person' => $person,
            'typed' => $data,
            'preview' => $this->payroll->preview($person, $year, $month, $this->typed($data)),
            'exists' => Salary::query()->where(['user_id' => $person->id, 'year' => $year, 'month' => $month])->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $person = $this->person((int) $data['user_id']);
        [$year, $month] = $this->period($data['month']);

        $salary = $this->payroll->save($person, $year, $month, $this->typed($data), $this->user());

        return redirect()->route('people.salaries.show', $salary->id)->with('toast', ['type' => 'success', 'message' => 'Salary slip saved'])->with('slip_saved', true);
    }

    public function show(int $id): View
    {
        return view('people.salaries.show', ['salary' => $this->find($id)->load(['lines', 'user'])]);
    }

    public function print(int $id): Response
    {
        $salary = $this->find($id)->load(['lines', 'user']);

        return Pdf::loadView('pdf.salary', ['salary' => $salary])->download('salary-'.str($salary->user->name)->slug().'-'.$salary->year.'-'.str_pad((string) $salary->month, 2, '0', STR_PAD_LEFT).'.pdf');
    }

    public function delete(int $id): View
    {
        $salary = $this->find($id);

        return view('crud.delete', [
            'routeBase' => 'people.salaries', 'singular' => 'Salary slip', 'plural' => 'Salary slips', 'titleAttribute' => 'id',
            'record' => $salary, 'blocked' => null,
            'summary' => [
                'Employee' => (string) $salary->user?->name,
                'Month' => $salary->periodLabel(),
                'Net' => money($salary->net_pkr, 'PKR', 0),
                'What happens' => 'The security entry, advance repayment, holiday payout and penalties of this slip are reversed.',
            ],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->payroll->delete($this->find($id));

        return $this->done('people.salaries.index', 'Salary slip deleted and its effects reversed');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'month' => ['required', 'date_format:Y-m'],
            'working_days' => ['nullable', 'integer', 'between:1,31'],
            'unpaid_days' => ['nullable', 'integer', 'between:0,31'],
            'half_days' => ['nullable', 'integer', 'between:0,31'],
            'lates' => ['nullable', 'integer', 'between:0,100'],
            'commission' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'other_bonus' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'add_profit_bonus' => ['nullable', 'boolean'],
            'include_penalties' => ['nullable', 'boolean'],
            'holiday_payout_days' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'security_payback' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function typed(array $data): array
    {
        return [
            ...array_filter($data, fn ($value) => $value !== null && $value !== ''),
            'add_profit_bonus' => (bool) ($data['add_profit_bonus'] ?? false),
            'include_penalties' => (bool) ($data['include_penalties'] ?? true),
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(string $month): array
    {
        [$year, $number] = array_map('intval', explode('-', $month));

        return [$year, max(1, min(12, $number))];
    }

    private function person(int $id): User
    {
        $person = User::query()->findOrFail($id);

        if (! $person->isVisibleTo($this->user(), 'salary')) {
            $this->deny();
        }

        return $person;
    }

    private function find(int $id): Salary
    {
        $salary = Salary::query()->findOrFail($id);

        if (! $salary->isVisibleTo($this->user(), 'salary')) {
            $this->deny();
        }

        return $salary;
    }
}
