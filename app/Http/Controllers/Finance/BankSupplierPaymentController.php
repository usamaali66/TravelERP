<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Supplier;
use App\Services\Ledger\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Supplier Payments" on Bank reconciliation: pay a supplier straight from a company bank account.
 * One entry takes the money off the bank balance and adds the payment to the supplier's ledger.
 */
class BankSupplierPaymentController extends Controller
{
    public function __construct(private readonly LedgerService $ledger) {}

    public function create(Request $request): View
    {
        $accounts = BankAccount::query()->withTotals()->orderBy('name')->get();

        return view('finance.reconciliation.supplier-payment', [
            'accounts' => $accounts->mapWithKeys(fn (BankAccount $a) => [$a->id => $a->label().' — balance '.money($a->balance(), $a->currency)]),
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
            'selected' => $request->integer('account') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')],
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'paid_on' => ['required', 'date', 'before_or_equal:'.company_today()->toDateString()],
            'reference' => ['nullable', 'string', 'max:120'],
        ], [], ['bank_account_id' => 'bank', 'supplier_id' => 'supplier', 'paid_on' => 'payment date', 'reference' => 'payment reference']);

        $account = BankAccount::query()->findOrFail((int) $data['bank_account_id']);
        $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
        $payment = $this->ledger->payFromBank($account, $supplier, $data, $this->user());

        return redirect()->route('finance.reconciliation.index', ['account' => $account->id])
            ->with('toast', ['type' => 'success', 'message' => money($payment->amount, $payment->currency).' paid to '.$supplier->name]);
    }
}
