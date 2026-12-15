<?php

namespace App\Http\Controllers\Finance;

use App\Enums\BankLineStatus;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\SupplierPayment;
use App\Services\Ledger\LedgerService;
use App\Services\Reconciliation\ReconciliationMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Statement lines: typed in manually, matched, unmatched, disputed, removed.
 */
class BankLineController extends Controller
{
    public function __construct(private readonly ReconciliationMatcher $matcher, private readonly LedgerService $ledger) {}

    public function create(Request $request): View
    {
        return view('finance.reconciliation.line', [
            'accounts' => BankAccount::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (BankAccount $a) => [$a->id => $a->label()]),
            'selected' => $request->integer('account') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')],
            'line_date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:250'],
            'amount' => ['required', 'numeric', 'not_in:0', 'between:-999999999,999999999'],
        ]);

        BankStatementLine::query()->create([...$data, 'status' => BankLineStatus::Unmatched]);

        return redirect()->route('finance.reconciliation.index', ['account' => $data['bank_account_id']])->with('toast', ['type' => 'success', 'message' => 'Statement line added']);
    }

    public function match(Request $request, int $id): RedirectResponse
    {
        $line = BankStatementLine::query()->findOrFail($id);
        $data = $request->validate(['payments' => ['required', 'array', 'min:1'], 'payments.*' => ['integer']]);

        $this->matcher->match($line, array_map('intval', $data['payments']), $this->user());

        return back()->with('toast', ['type' => 'success', 'message' => 'Matched'])->with('matched_line', $line->id);
    }

    public function unmatch(int $id): RedirectResponse
    {
        $this->matcher->unmatch(BankStatementLine::query()->findOrFail($id));

        return back()->with('toast', ['type' => 'success', 'message' => 'Match removed']);
    }

    public function dispute(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $this->matcher->dispute(BankStatementLine::query()->findOrFail($id), $data['note']);

        return back()->with('toast', ['type' => 'success', 'message' => 'Marked as disputed']);
    }

    public function delete(int $id): View
    {
        $line = BankStatementLine::query()->findOrFail($id);
        $supplierPayment = SupplierPayment::query()->with('supplier')->where('bank_line_id', $line->id)->first();

        return view('crud.delete', [
            'routeBase' => 'finance.bank-lines', 'singular' => 'Statement line', 'plural' => 'Bank reconciliation', 'titleAttribute' => 'reference',
            'record' => $line,
            'indexUrl' => route('finance.reconciliation.index'), 'cancelUrl' => route('finance.reconciliation.index'),
            'blocked' => $line->status === BankLineStatus::Matched ? 'Unmatch this line first.' : null,
            'summary' => ['Date' => fmt_date($line->line_date), 'Amount' => money($line->amount, $line->account->currency ?? 'GBP'), 'Description' => (string) $line->description,
                ...($supplierPayment ? ['What happens' => 'The payment to '.$supplierPayment->supplier->name.' is also removed from the supplier ledger.'] : [])],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $line = BankStatementLine::query()->findOrFail($id);

        if ($line->status === BankLineStatus::Matched) {
            return redirect()->route('finance.bank-lines.delete', $id)->with('toast', ['type' => 'error', 'message' => 'Unmatch this line first.']);
        }

        // A supplier payment made from this account goes with its line, so ledger and bank stay the same.
        $supplierPayment = SupplierPayment::query()->where('bank_line_id', $line->id)->first();
        $supplierPayment !== null ? $this->ledger->deletePayment($supplierPayment) : $line->delete();

        return $this->done('finance.reconciliation.index', 'Statement line removed');
    }
}
