<?php

use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Ledger\LedgerService;

/*
| "Supplier Payments" on Bank reconciliation: one entry takes the money off the bank and records it for the supplier.
*/

function bankBalance(BankAccount $account): string
{
    return BankAccount::query()->withTotals()->findOrFail($account->id)->balance();
}

test('a supplier payment from a bank account lowers its balance and appears in the supplier ledger', function () {
    actingAsRole('creator');
    $account = BankAccount::factory()->create(['currency' => 'GBP', 'opening_balance' => '1000.00', 'is_active' => true]);
    $supplier = Supplier::factory()->create(['name' => 'Ticket House', 'billing_currency' => 'GBP']);

    $this->get(route('finance.reconciliation.index'))->assertOk()->assertSee('Supplier Payments');
    $this->get(route('finance.bank-supplier-payments.create'))->assertOk()
        ->assertSee('Select bank')->assertSee('Ticket House')->assertSee('value="'.company_today()->toDateString().'"', false);

    $this->post(route('finance.bank-supplier-payments.store'), [
        'bank_account_id' => $account->id, 'supplier_id' => $supplier->id, 'amount' => '250.50', 'paid_on' => company_today()->toDateString(), 'reference' => 'PAY-77',
    ])->assertSessionHasNoErrors()->assertRedirect(route('finance.reconciliation.index', ['account' => $account->id]));

    $payment = SupplierPayment::query()->sole();
    expect(bankBalance($account))->toBe('749.50')
        ->and($payment->amount)->toBe('250.50')->and($payment->currency)->toBe('GBP')->and($payment->reference)->toBe('PAY-77')
        ->and($payment->bankLine->amount)->toBe('-250.50');

    $this->get(route('finance.reconciliation.index', ['account' => $account->id]))->assertSee('Supplier payment: Ticket House');
    $this->get(route('finance.ledger.statement', $supplier->id))->assertOk()->assertSee('250.50');
})->group('REC-09');

test('editing or removing that payment from either screen keeps the bank and the ledger the same', function () {
    $user = actingAsRole('creator');
    $account = BankAccount::factory()->create(['currency' => 'GBP', 'opening_balance' => '1000.00']);
    $supplier = Supplier::factory()->create(['billing_currency' => 'GBP']);
    $pay = fn () => app(LedgerService::class)->payFromBank($account, $supplier, ['amount' => '100', 'paid_on' => company_today()->toDateString()], $user);

    $payment = $pay();
    $this->put(route('finance.ledger-payments.update', $payment->id), [
        'supplier_id' => $supplier->id, 'paid_on' => company_today()->toDateString(), 'amount' => '175', 'currency' => 'GBP',
    ])->assertSessionHasNoErrors();
    expect(bankBalance($account))->toBe('825.00');

    $this->delete(route('finance.ledger-payments.destroy', $payment->id))->assertRedirect();
    expect(bankBalance($account))->toBe('1000.00')->and(BankStatementLine::query()->count())->toBe(0);

    $second = $pay();
    $this->delete(route('finance.bank-lines.destroy', $second->bank_line_id))->assertRedirect();
    expect(bankBalance($account))->toBe('1000.00')->and(SupplierPayment::query()->count())->toBe(0);
})->group('REC-09');

test('only people who run both the bank and the supplier ledger can pay a supplier this way', function () {
    actingAsRole('agent');

    $this->assertDenied($this->get(route('finance.bank-supplier-payments.create')));
    $this->assertDenied($this->post(route('finance.bank-supplier-payments.store'), []));
    expect(SupplierPayment::query()->count())->toBe(0);
})->group('REC-09', 'SEC-08');
