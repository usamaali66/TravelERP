<?php

namespace App\Http\Controllers\Finance;

use App\Enums\BankLineStatus;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Money taken out of a bank account, typed by hand. It is kept as a statement line with a negative amount,
 * so the account balance follows. Removing it goes through the statement line delete screen.
 */
class BankWithdrawalController extends Controller
{
    public function create(Request $request): View
    {
        $accounts = BankAccount::query()->where('is_active', true)->withTotals()->orderBy('name')->get();

        return view('finance.reconciliation.withdrawal', [
            'accounts' => $accounts->mapWithKeys(fn (BankAccount $a) => [$a->id => $a->label().' — balance '.money($a->balance(), $a->currency)]),
            'selected' => $request->integer('account') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')],
            'line_date' => ['required', 'date', 'before_or_equal:'.company_today()->toDateString()],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'reference' => ['nullable', 'string', 'max:250'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        BankStatementLine::query()->create([
            ...$data,
            'description' => $data['description'] ?? 'Withdrawal',
            'amount' => Money::round(Money::sub('0', (string) $data['amount'])),
            'is_withdrawal' => true,
            'status' => BankLineStatus::Unmatched,
        ]);

        return redirect()->route('finance.reconciliation.index', ['account' => $data['bank_account_id']])->with('toast', ['type' => 'success', 'message' => 'Withdrawal saved']);
    }
}
