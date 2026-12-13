<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\Salary;
use App\Services\Payroll\PayrollService;
use App\Services\Payroll\SalarySlipPdf;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * "My salary": the user's own months. Until the Creator saves the slip, this month and the one before show a live
 * estimate: fines and the other automatic deductions come off the moment they are recorded.
 */
class MySalaryController extends Controller
{
    /** Months without a slip that show the live estimate: this one and the one before. */
    private const LIVE_MONTHS = 2;

    public function __construct(
        private readonly PayrollService $payroll,
        private readonly SalarySlipPdf $slipPdf,
    ) {}

    public function index(): View
    {
        $user = $this->user();
        $slips = Salary::query()->where('user_id', $user->id)->with('lines')->get()->keyBy(fn (Salary $s) => sprintf('%04d-%02d', $s->year, $s->month));
        $start = Carbon::now(company_tz())->startOfMonth();
        $first = $user->joining_date ? Carbon::parse($user->joining_date)->startOfMonth() : $start->copy()->subMonths(11);

        $months = [];
        for ($i = 0, $month = $start->copy(); $i < 24 && $month->gte($first->copy()->subDay()); $i++, $month->subMonthNoOverflow()) {
            $key = $month->format('Y-m');
            $live = $i < self::LIVE_MONTHS && ! $slips->has($key) ? $this->payroll->preview($user, $month->year, $month->month) : null;
            $months[] = [
                'key' => $key,
                'label' => $month->format('F Y'),
                'profit' => $slips->has($key) ? (string) $slips[$key]->total_profit_gbp : ($live['profit'] ?? $this->payroll->monthProfit($user, $month->year, $month->month)),
                'slip' => $slips[$key] ?? null,
                'live' => $live,
            ];
        }

        return view('people.my-salary.index', ['user' => $user, 'months' => $months]);
    }

    public function show(int $id): View
    {
        return view('people.salaries.show', ['salary' => $this->find($id), 'own' => true]);
    }

    public function print(int $id): Response
    {
        return $this->slipPdf->download($this->find($id));
    }

    private function find(int $id): Salary
    {
        $salary = Salary::query()->with(['lines', 'user'])->findOrFail($id);

        if ($salary->user_id !== $this->user()->id) {
            $this->deny();
        }

        return $salary;
    }
}
