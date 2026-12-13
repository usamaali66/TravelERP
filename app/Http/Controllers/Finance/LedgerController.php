<?php

namespace App\Http\Controllers\Finance;

use App\Exports\LedgerStatementExport;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Services\Ledger\LedgerService;
use App\Services\Ledger\WeeklyCostService;
use App\Support\Lookup;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Supplier ledger: summary of every supplier, and one supplier's statement (print, PDF, Excel).
 */
class LedgerController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly WeeklyCostService $weekly,
    ) {}

    public function index(Request $request): View
    {
        $from = $this->date($request, 'from');
        $to = $this->date($request, 'to');
        $rows = $this->ledger->summary($from, $to);

        return view('finance.ledger.index', [
            'from' => $from,
            'to' => $to,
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
            'methods' => Lookup::options('payment_methods'),
            'payments' => $model->payments()->with('bookings')
                ->when($this->date($request, 'pay_from'), fn ($query, $date) => $query->whereDate('paid_on', '>=', $date))
                ->when($this->date($request, 'pay_to'), fn ($query, $date) => $query->whereDate('paid_on', '<=', $date))
                ->latest('paid_on')->limit(200)->get(),
            'adjustments' => $model->adjustments()->with('booking')
                ->when($this->date($request, 'adj_from'), fn ($query, $date) => $query->whereDate('adjusted_on', '>=', $date))
                ->when($this->date($request, 'adj_to'), fn ($query, $date) => $query->whereDate('adjusted_on', '<=', $date))
                ->latest('adjusted_on')->limit(200)->get(),
            'filters' => [
                'pay_from' => $this->date($request, 'pay_from'), 'pay_to' => $this->date($request, 'pay_to'),
                'adj_from' => $this->date($request, 'adj_from'), 'adj_to' => $this->date($request, 'adj_to'),
            ],
        ]);
    }

    /**
     * "Mark as paid" on one statement row: records a payment of exactly that ticket's cost.
     */
    public function pay(Request $request, int $supplier): RedirectResponse
    {
        $model = Supplier::query()->findOrFail($supplier);
        $data = $request->validate([
            'only' => ['required', 'string', 'regex:/^(bookings|costs):\d+$/'],
            'paid_on' => ['required', 'date'],
            'method' => ['nullable', Rule::in(Lookup::keys('payment_methods'))],
            'reference' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        [$kind, $id] = explode(':', $data['only']);

        $payment = $this->weekly->pay($model, [...$data, $kind => [(int) $id]], $this->user(), issuedOnly: false)->first();

        $url = route('finance.ledger.statement', array_filter(['supplier' => $model->id, 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null]));

        return redirect()->to($url.'#line-'.$kind.'-'.$id)
            ->with('toast', ['type' => 'success', 'message' => 'Marked as paid: '.money($payment->amount, $payment->currency)]);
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
        return [
            $this->date($request, 'from') ?? company_today()->subMonths(3)->startOfMonth()->toDateString(),
            $this->date($request, 'to') ?? company_today()->toDateString(),
        ];
    }

    /**
     * A date from the calendar filter, or null when it is missing or not a date.
     */
    private function date(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
