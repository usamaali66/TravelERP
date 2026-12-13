<?php

namespace App\Services\Payroll;

use App\Models\Salary;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * The printed salary slip: the same file for the Creator and for the employee.
 */
class SalarySlipPdf
{
    public function download(Salary $salary): Response
    {
        $salary->loadMissing(['lines', 'user.designation', 'user.department']);

        return Pdf::loadView('pdf.salary', ['salary' => $salary])
            ->download('salary-'.str($salary->employeeName())->slug().'-'.$salary->year.'-'.str_pad((string) $salary->month, 2, '0', STR_PAD_LEFT).'.pdf');
    }
}
