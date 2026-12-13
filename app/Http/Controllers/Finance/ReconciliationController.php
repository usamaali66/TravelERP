<?php

namespace App\Http\Controllers\Finance;

use App\Enums\BankLineStatus;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\BookingPayment;
use App\Services\Reconciliation\ReconciliationMatcher;
use App\Support\Lookup;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bank reconciliation: match incoming payments with statement lines, and the period report.
 */
class ReconciliationController extends Controller
{
    public function __construct(private readonly ReconciliationMatcher $matcher) {}

    public function index(Request $request): View
    {
        $accounts = BankAccount::query()->withTotals()->orderBy('name')->get();
        $account = $accounts->firstWhere('id', $request->integer('account')) ?? $accounts->firstWhere('is_active', true) ?? $accounts->first();

        $unmatched = $account ? BankStatementLine::query()->where('bank_account_id', $account->id)
            ->where('status', BankLineStatus::Unmatched->value)->where('amount', '>', 0)->with('account')->orderBy('line_date')->limit(50)->get() : collect();

        return view('finance.reconciliation.index', [
            'accounts' => $accounts,
            'totals' => $accounts->groupBy('currency')->map(fn ($same): string => Money::round(Money::add('0', ...$same->map(fn (BankAccount $a): string => $a->balance())->values()->all()))),
            'withdrawals' => $account ? BankStatementLine::query()->where('bank_account_id', $account->id)->where('is_withdrawal', true)->latest('line_date')->latest('id')->limit(20)->get() : collect(),
            'account' => $account,
            'unmatched' => $unmatched->map(fn (BankStatementLine $line) => ['line' => $line, 'suggestions' => $this->matcher->suggest($line)]),
            'matched' => $account ? BankStatementLine::query()->where('bank_account_id', $account->id)->where('status', BankLineStatus::Matched->value)->with('payments.booking')->latest('matched_at')->limit(20)->get() : collect(),
            'disputed' => $account ? BankStatementLine::query()->where('bank_account_id', $account->id)->where('status', BankLineStatus::Disputed->value)->get() : collect(),
            'receipts' => BookingPayment::query()->whereNull('bank_line_id')->with('booking')->orderByDesc('paid_at')->limit(50)->get(),
            'imports' => $account ? BankStatementImport::query()->where('bank_account_id', $account->id)->latest()->limit(10)->get() : collect(),
            'counts' => [
                'unmatched_lines' => $account ? BankStatementLine::query()->where('bank_account_id', $account->id)->where('is_withdrawal', false)->where('status', BankLineStatus::Unmatched->value)->count() : 0,
                'unmatched_receipts' => BookingPayment::query()->whereNull('bank_line_id')->count(),
                'matched' => $account ? BankStatementLine::query()->where('bank_account_id', $account->id)->where('status', BankLineStatus::Matched->value)->count() : 0,
                'disputed' => $account ? BankStatementLine::query()->where('bank_account_id', $account->id)->where('status', BankLineStatus::Disputed->value)->count() : 0,
            ],
        ]);
    }

    public function report(Request $request): View|StreamedResponse
    {
        $report = $this->buildReport($request);

        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($report): void {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Reconciliation report', $report['from'], $report['to']]);
                fputcsv($out, []);
                fputcsv($out, ['Method', 'Total (GBP)', 'Matched (GBP)']);
                foreach ($report['methods'] as $row) {
                    fputcsv($out, [$row['label'], $row['total'], $row['matched']]);
                }
                fputcsv($out, []);
                fputcsv($out, ['Source', 'Total (GBP)']);
                foreach ($report['sources'] as $row) {
                    fputcsv($out, [$row['label'], $row['total']]);
                }
                fputcsv($out, []);
                fputcsv($out, ['Unmatched receipts']);
                foreach ($report['receipts'] as $payment) {
                    fputcsv($out, [$payment->paid_at->toDateString(), $payment->booking?->invoice_no, $payment->amount_gbp, Lookup::label('payment_methods', $payment->method)]);
                }
                fputcsv($out, []);
                fputcsv($out, ['Unmatched statement lines']);
                foreach ($report['lines'] as $line) {
                    fputcsv($out, [$line->line_date->toDateString(), $line->description, $line->reference, $line->amount, $line->status->label()]);
                }
                fclose($out);
            }, 'reconciliation-'.$report['from'].'-'.$report['to'].'.csv', ['Content-Type' => 'text/csv']);
        }

        return view('finance.reconciliation.report', $report);
    }

    public function reportPdf(Request $request): Response
    {
        return Pdf::loadView('pdf.reconciliation', $this->buildReport($request))->download('reconciliation-report.pdf');
    }

    /**
     * Totals per method and per source, and every unmatched item, for a date range.
     *
     * @return array<string, mixed>
     */
    private function buildReport(Request $request): array
    {
        $valid = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
        $from = $valid($request->query('from')) ? $request->query('from') : company_today()->startOfMonth()->toDateString();
        $to = $valid($request->query('to')) ? $request->query('to') : company_today()->toDateString();

        $payments = BookingPayment::query()->whereDate('paid_at', '>=', $from)->whereDate('paid_at', '<=', $to)->with('booking')->get();

        $methods = collect(Lookup::options('payment_methods'))->map(fn ($label, $key) => [
            'label' => $label,
            'total' => Money::round(Money::add('0', ...$payments->where('method', $key)->pluck('amount_gbp')->map(fn ($v) => (string) $v)->all())),
            'matched' => Money::round(Money::add('0', ...$payments->where('method', $key)->whereNotNull('bank_line_id')->pluck('amount_gbp')->map(fn ($v) => (string) $v)->all())),
        ])->values();

        $sources = collect(Lookup::options('payment_sources'))->map(fn ($label, $key) => [
            'label' => $label,
            'total' => Money::round(Money::add('0', ...$payments->where('source', $key)->pluck('amount_gbp')->map(fn ($v) => (string) $v)->all())),
        ])->values();

        return [
            'from' => $from,
            'to' => $to,
            'methods' => $methods,
            'sources' => $sources,
            'receipts' => $payments->whereNull('bank_line_id')->values(),
            'lines' => BankStatementLine::query()->where('is_withdrawal', false)->whereIn('status', [BankLineStatus::Unmatched->value, BankLineStatus::Disputed->value])
                ->whereDate('line_date', '>=', $from)->whereDate('line_date', '<=', $to)->with('account')->orderBy('line_date')->get(),
        ];
    }
}
