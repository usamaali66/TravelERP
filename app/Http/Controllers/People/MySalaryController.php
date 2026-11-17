<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\Salary;
use App\Services\Payroll\PayrollService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * "My salary": the user's own months. Total profit is live for the current month; the slip
 * figures appear once the Creator has saved the slip.
 */
class MySalaryController extends Controller
{
    public function __construct(private readonly PayrollService $payroll) {}

    public function index(): View
    {
        $user = $this->user();
        $slips = Salary::query()->where('user_id', $user->id)->with('lines')->get()->keyBy(fn (Salary $s) => sprintf('%04d-%02d', $s->year, $s->month));
        $start = Carbon::now(company_tz())->startOfMonth();
        $first = $user->joining_date ? Carbon::parse($user->joining_date)->startOfMonth() : $start->copy()->subMonths(11);

        $months = [];
        for ($i = 0, $month = $start->copy(); $i < 24 && $month->gte($first->copy()->subDay()); $i++, $month->subMonthNoOverflow()) {
            $key = $month->format('Y-m');
            $months[] = [
                'key' => $key,
                'label' => $month->format('F Y'),
                'profit' => $slips->has($key) ? (string) $slips[$key]->total_profit_gbp : $this->payroll->monthProfit($user, $month->year, $month->month),
                'slip' => $slips[$key] ?? null,
                'current' => $i === 0,
            ];
        }

        return view('people.my-salary.index', ['user' => $user, 'months' => $months]);
    }

    public function show(int $id): View
    {
        $salary = Salary::query()->with(['lines', 'user'])->findOrFail($id);

        if ($salary->user_id !== $this->user()->id) {
            $this->deny();
        }

        return view('people.salaries.show', ['salary' => $salary, 'own' => true]);
    }
}
