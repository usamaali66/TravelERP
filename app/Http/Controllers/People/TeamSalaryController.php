<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\Salary;
use App\Models\User;
use App\Services\Payroll\PayrollService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * "Team salary" (read-only): each agent in scope side by side for one month:
 * total profit, basic salary, commission, bonus, deductions and net.
 */
class TeamSalaryController extends Controller
{
    public function __construct(private readonly PayrollService $payroll) {}

    public function index(Request $request): View
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? (string) $request->query('month') : Carbon::now(company_tz())->format('Y-m');
        [$year, $number] = array_map('intval', explode('-', $month));
        $user = $this->user();

        $people = User::query()->visibleTo($user, 'team_salary')->where('id', '!=', $user->id)->orderBy('name')->get();
        $slips = Salary::query()->where(['year' => $year, 'month' => $number])->whereIn('user_id', $people->pluck('id'))->with('lines')->get()->keyBy('user_id');

        $rows = $people->map(function (User $person) use ($slips, $year, $number) {
            $slip = $slips[$person->id] ?? null;

            return [
                'person' => $person,
                'profit' => $slip ? (string) $slip->total_profit_gbp : $this->payroll->monthProfit($person, $year, $number),
                'basic' => $slip ? (string) $slip->basic_salary : (string) $person->basic_salary,
                'slip' => $slip,
            ];
        });

        return view('people.team-salary.index', ['rows' => $rows, 'month' => $month, 'label' => Carbon::create($year, $number, 1)->format('F Y')]);
    }
}
