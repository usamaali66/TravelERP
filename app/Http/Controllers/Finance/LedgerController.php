<?php

namespace App\Http\Controllers\Finance;

use App\Exports\LedgerStatementExport;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Services\Ledger\LedgerService;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Supplier ledger: summary of every supplier, and one supplier's statement (print, PDF, Excel).
 */
class LedgerController extends Controller
{
    public function __construct(private readonly LedgerService $ledger) {}

    public function index(): View
    {
        $rows = $this->ledger->summary();

        return view('finance.ledger.index', [
            'rows' => $rows,
            'total' => Money::round(Money::add('0', ...$rows->pluck('balance')->all())),
        ]);
    }

    public function statement(Request $request, int $supplier): View
    {
        $model = Supplier::query()->findOrFail($supplier);
        [$from, $to] = $this->range($request);

        return view('finance.ledger.statement', [
            'supplier' => $model,
            'from' => $from,
            'to' => $to,
            'statement' => $this->ledger->statement($model, $from, $to),
            'byCurrency' => $this->ledger->byCurrency($model),
            'payments' => $model->payments()->with('bookings')->latest('paid_on')->limit(50)->get(),
            'adjustments' => $model->adjustments()->with('booking')->latest('adjusted_on')->limit(50)->get(),
        ]);
    }

    public function excel(Request $request, int $supplier): BinaryFileResponse
    {
        $model = Supplier::query()->findOrFail($supplier);
        [$from, $to] = $this->range($request);

        return Excel::download(new LedgerStatementExport($model->name, $this->ledger->statement($model, $from, $to)), 'statement-'.str($model->name)->slug().'-'.$from.'-'.$to.'.xlsx');
    }

    public function pdf(Request $request): Response
    {
        $model = Supplier::query()->findOrFail((int) $request->query('supplier'));
        [$from, $to] = $this->range($request);

        return Pdf::loadView('pdf.statement', ['supplier' => $model, 'from' => $from, 'to' => $to, 'statement' => $this->ledger->statement($model, $from, $to)])
            ->download('statement-'.str($model->name)->slug().'.pdf');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Request $request): array
    {
        $valid = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);

        return [
            $valid($request->query('from')) ? $request->query('from') : company_today()->subMonths(3)->startOfMonth()->toDateString(),
            $valid($request->query('to')) ? $request->query('to') : company_today()->toDateString(),
        ];
    }
}
