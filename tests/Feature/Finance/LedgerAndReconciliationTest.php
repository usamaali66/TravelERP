<?php

use App\Enums\BankLineStatus;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\ExchangeRate;
use App\Models\Supplier;
use App\Services\Ledger\LedgerService;
use App\Services\Reconciliation\ReconciliationMatcher;
use Illuminate\Http\UploadedFile;

/*
| Supplier ledger (16.2) and bank reconciliation (16.3).
*/

function supplierRow(Supplier $supplier): array
{
    return app(LedgerService::class)->summary()->firstWhere('supplier.id', $supplier->id);
}

test('the balance is owed minus paid plus or minus adjustments', function () {
    $supplier = Supplier::query()->create(['name' => 'Sky Consolidators', 'billing_currency' => 'GBP']);
    Booking::factory()->create(['supplier_id' => $supplier->id, 'supplier_cost_gbp' => '650.00', 'supplier_cost_amount' => '650.00']);
    Booking::factory()->create(['supplier_id' => $supplier->id, 'supplier_cost_gbp' => '350.00', 'supplier_cost_amount' => '350.00']);
    actingAsRole('creator');

    $this->post(route('finance.ledger-payments.store'), ['supplier_id' => $supplier->id, 'paid_on' => '2026-03-05', 'amount' => '400', 'currency' => 'GBP'])->assertSessionHasNoErrors();
    $this->post(route('finance.ledger-adjustments.store'), ['supplier_id' => $supplier->id, 'adjusted_on' => '2026-03-06', 'kind' => 'credit_note', 'direction' => 'decrease', 'amount' => '50', 'currency' => 'GBP'])->assertSessionHasNoErrors();
    $this->post(route('finance.ledger-adjustments.store'), ['supplier_id' => $supplier->id, 'adjusted_on' => '2026-03-07', 'kind' => 'supplier_penalty', 'direction' => 'increase', 'amount' => '20', 'currency' => 'GBP'])->assertSessionHasNoErrors();

    $row = supplierRow($supplier);
    expect($row['owed'])->toBe('1000.00')->and($row['paid'])->toBe('400.00')->and($row['adjustments'])->toBe('-30.00')->and($row['balance'])->toBe('570.00');

    $this->get(route('finance.ledger.index'))->assertOk()->assertSee('GBP 570.00');
})->group('LDG-01', 'LDG-02', 'LDG-03', 'LDG-04');

test('the ledger follows booking changes and deletes automatically', function () {
    $supplier = Supplier::query()->create(['name' => 'Auto Supplier', 'billing_currency' => 'GBP']);
    $booking = Booking::factory()->create(['supplier_id' => $supplier->id, 'supplier_cost_gbp' => '500.00']);
    expect(supplierRow($supplier)['balance'])->toBe('500.00');

    $booking->update(['supplier_cost_gbp' => '450.00']);
    expect(supplierRow($supplier)['balance'])->toBe('450.00');

    $booking->delete();
    expect(supplierRow($supplier)['balance'])->toBe('0.00');
})->group('LDG-07');

test('payments in another currency are converted and shown per original currency', function () {
    ExchangeRate::query()->create(['currency_code' => 'PKR', 'rate_to_gbp' => '0.0028', 'effective_date' => '2026-01-01']);
    $supplier = Supplier::query()->create(['name' => 'Karachi Travel', 'billing_currency' => 'PKR']);
    Booking::factory()->create(['supplier_id' => $supplier->id, 'supplier_cost_amount' => '200000', 'supplier_cost_currency' => 'PKR', 'supplier_cost_gbp' => '560.00']);
    actingAsRole('creator');

    $this->post(route('finance.ledger-payments.store'), ['supplier_id' => $supplier->id, 'paid_on' => '2026-03-05', 'amount' => '100000', 'currency' => 'PKR'])->assertSessionHasNoErrors();

    $row = supplierRow($supplier);
    expect($row['paid'])->toBe('280.00')->and($row['balance'])->toBe('280.00')->and($row['by_currency']['PKR'])->toBe('100000.00');
})->group('LDG-04');

test('the statement has an opening balance, dated lines and a running balance', function () {
    $supplier = Supplier::query()->create(['name' => 'Statement Supplier', 'billing_currency' => 'GBP']);
    $old = Booking::factory()->create(['supplier_id' => $supplier->id, 'supplier_cost_gbp' => '300.00']);
    $old->forceFill(['created_at' => '2026-01-10 10:00:00'])->saveQuietly();
    $new = Booking::factory()->create(['supplier_id' => $supplier->id, 'supplier_cost_gbp' => '200.00']);
    $new->forceFill(['created_at' => '2026-03-02 10:00:00'])->saveQuietly();
    app(LedgerService::class)->recordPayment($supplier, ['paid_on' => '2026-03-10', 'amount' => '150', 'currency' => 'GBP'], [], creator());

    $statement = app(LedgerService::class)->statement($supplier, '2026-03-01', '2026-03-31');

    expect($statement['opening'])->toBe('300.00')
        ->and(array_column($statement['lines'], 'balance'))->toBe(['500.00', '350.00'])
        ->and($statement['closing'])->toBe('350.00');

    actingAsRole('creator');
    $this->get(route('finance.ledger.statement', ['supplier' => $supplier->id, 'from' => '2026-03-01', 'to' => '2026-03-31']))->assertOk()->assertSee('Opening balance')->assertSee($new->invoice_no);
    $this->get(route('finance.ledger.excel', ['supplier' => $supplier->id]))->assertOk()->assertDownload();
    $this->get(route('finance.ledger.pdf', ['supplier' => $supplier->id]))->assertOk()->assertHeader('content-type', 'application/pdf');
})->group('LDG-05', 'LDG-06');

test('the ledger is for the creator only by default', function () {
    actingAsRole('team-manager');

    $this->assertDenied($this->get(route('finance.ledger.index')));
    $this->assertDenied($this->get(route('finance.reconciliation.index')));
})->group('ROL-08');

function statementCsv(string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, $content);

    return new UploadedFile($path, 'statement.csv', 'text/csv', null, true);
}

test('a csv statement is previewed, mapped and imported, and duplicates are skipped', function () {
    actingAsRole('creator');
    $account = BankAccount::query()->create(['name' => 'Main account', 'currency' => 'GBP']);
    $csv = "Date,Details,Ref,Amount\n05/03/2026,TEYA YFHL7 KHAN,TX1,388.00\n06/03/2026,Bank fee,,-5.00\n";

    $preview = $this->post(route('finance.bank-imports.preview'), ['bank_account_id' => $account->id, 'file' => statementCsv($csv)])->assertOk();
    $token = $preview->viewData('preview')['token'];

    $map = ['bank_account_id' => $account->id, 'token' => $token, 'original_name' => 'statement.csv', 'date' => 0, 'description' => 1, 'reference' => 2, 'amount' => 3, 'date_format' => 'd/m/Y', 'has_header' => '1'];
    $this->post(route('finance.bank-imports.store'), $map)->assertSessionHasNoErrors()->assertSessionHas('toast.message', 'Imported 2 line(s), skipped 0 duplicate(s).');

    $again = $this->post(route('finance.bank-imports.preview'), ['bank_account_id' => $account->id, 'file' => statementCsv($csv)]);
    $this->post(route('finance.bank-imports.store'), [...$map, 'token' => $again->viewData('preview')['token']])->assertSessionHas('toast.message', 'Imported 0 line(s), skipped 2 duplicate(s).');

    expect(BankStatementLine::query()->count())->toBe(2)
        ->and(BankStatementLine::query()->where('amount', '388.00')->value('description'))->toBe('TEYA YFHL7 KHAN');
})->group('REC-02');

test('suggestions use the date window, the card fee tolerance and the invoice number', function () {
    $account = BankAccount::query()->create(['name' => 'Main account', 'currency' => 'GBP']);
    $booking = Booking::factory()->create(['invoice_no' => 'YFHL-T7', 'customer_name' => 'Ali Khan']);
    $card = BookingPayment::query()->create(['booking_id' => $booking->id, 'amount' => '400.00', 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => '400.00', 'method' => 'payment_link', 'source' => 'teya', 'paid_at' => '2026-03-04']);
    $transfer = BookingPayment::query()->create(['booking_id' => Booking::factory()->create()->id, 'amount' => '400.00', 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => '400.00', 'method' => 'bank_transfer', 'source' => 'bank_transfer', 'paid_at' => '2026-03-04']);
    BookingPayment::query()->create(['booking_id' => Booking::factory()->create()->id, 'amount' => '388.00', 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => '388.00', 'method' => 'bank_transfer', 'source' => 'bank_transfer', 'paid_at' => '2026-02-01']);

    // The processor kept a 3% fee: 400 → 388.
    $line = BankStatementLine::query()->create(['bank_account_id' => $account->id, 'line_date' => '2026-03-05', 'description' => 'TEYA PAYOUT yfhl-t7', 'amount' => '388.00', 'status' => 'unmatched']);

    $suggestions = app(ReconciliationMatcher::class)->suggest($line);

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]['payment']->id)->toBe($card->id)
        ->and($suggestions[0]['reasons'])->toContain('Invoice number in the description');

    // A bank transfer must match exactly (0% tolerance).
    $exact = BankStatementLine::query()->create(['bank_account_id' => $account->id, 'line_date' => '2026-03-04', 'amount' => '400.00', 'status' => 'unmatched']);
    expect(app(ReconciliationMatcher::class)->suggest($exact)->pluck('payment.id')->all())->toContain($transfer->id);
})->group('REC-03', 'REC-04');

test('a match is confirmed by a person and can be undone; disputes keep a note', function () {
    actingAsRole('creator');
    $account = BankAccount::query()->create(['name' => 'Main account', 'currency' => 'GBP']);
    $payment = BookingPayment::query()->create(['booking_id' => Booking::factory()->create()->id, 'amount' => '120.00', 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => '120.00', 'method' => 'bank_transfer', 'source' => 'bank_transfer', 'paid_at' => '2026-03-04']);
    $line = BankStatementLine::query()->create(['bank_account_id' => $account->id, 'line_date' => '2026-03-04', 'amount' => '120.00', 'status' => 'unmatched']);

    $this->get(route('finance.reconciliation.index', ['account' => $account->id]))->assertOk()->assertSee('Confirm match');
    expect($payment->fresh()->bank_line_id)->toBeNull();

    $this->post(route('finance.bank-lines.match', $line->id), ['payments' => [$payment->id]])->assertRedirect();
    expect($line->fresh()->status)->toBe(BankLineStatus::Matched)->and($payment->fresh()->bank_line_id)->toBe($line->id);

    // A matched payment cannot be removed from its booking until unmatched.
    $this->delete(route('sales.payments.destroy', $payment->id))->assertRedirect(route('sales.payments.delete', $payment->id));

    $this->post(route('finance.bank-lines.unmatch', $line->id))->assertRedirect();
    expect($line->fresh()->status)->toBe(BankLineStatus::Unmatched)->and($payment->fresh()->bank_line_id)->toBeNull();

    $this->post(route('finance.bank-lines.dispute', $line->id), ['note' => 'Customer says paid twice'])->assertRedirect();
    expect($line->fresh()->status)->toBe(BankLineStatus::Disputed)->and($line->fresh()->dispute_note)->toBe('Customer says paid twice');
    $this->assertDatabaseHas('audit_logs', ['event' => 'updated', 'auditable_id' => $line->id]);
})->group('REC-05', 'REC-07', 'PAY-05');

test('the report totals per method and per source and lists unmatched items', function () {
    actingAsRole('creator');
    $booking = Booking::factory()->create();
    BookingPayment::query()->create(['booking_id' => $booking->id, 'amount' => '200.00', 'currency' => 'GBP', 'exchange_rate' => 1, 'amount_gbp' => '200.00', 'method' => 'card_charge', 'source' => 'paypal', 'paid_at' => company_today()->toDateString()]);

    $this->get(route('finance.reconciliation.report'))->assertOk()->assertSee('Per payment method')->assertSee('PayPal')->assertSee('GBP 200.00')->assertSee($booking->invoice_no);
    $this->get(route('finance.reconciliation.report', ['format' => 'csv']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $this->get(route('finance.reconciliation.report-pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
})->group('REC-06');

test('bank accounts store only the last four digits', function () {
    actingAsRole('creator');

    $this->post(route('finance.bank-accounts.store'), ['name' => 'Main', 'currency' => 'GBP', 'last4' => '12345678'])->assertSessionHasErrors('last4');
    $this->post(route('finance.bank-accounts.store'), ['name' => 'Main', 'currency' => 'GBP', 'last4' => '5678', 'is_active' => '1'])->assertSessionHasNoErrors();
})->group('REC-01');

test('each bank shows what it holds, and a withdrawal typed by hand comes off its balance', function () {
    actingAsRole('creator');
    $this->post(route('finance.bank-accounts.store'), ['name' => 'Main account', 'currency' => 'GBP', 'opening_balance' => '1000', 'is_active' => '1'])->assertSessionHasNoErrors();
    $main = BankAccount::query()->sole();
    BankStatementLine::query()->create(['bank_account_id' => $main->id, 'line_date' => '2026-03-02', 'amount' => '500.00', 'status' => 'unmatched']);
    $balance = fn (): string => BankAccount::query()->withTotals()->findOrFail($main->id)->balance();

    $this->get(route('finance.bank-withdrawals.create', ['account' => $main->id]))->assertOk()->assertSee('GBP 1,500.00');
    $this->post(route('finance.bank-withdrawals.store'), ['bank_account_id' => $main->id, 'line_date' => '2026-03-05', 'amount' => '200', 'description' => 'Cash for office rent'])->assertSessionHasNoErrors();
    $this->post(route('finance.bank-withdrawals.store'), ['bank_account_id' => $main->id, 'line_date' => '2026-03-05', 'amount' => '-5'])->assertSessionHasErrors('amount');

    expect($balance())->toBe('1300.00');
    $page = $this->get(route('finance.reconciliation.index', ['account' => $main->id]))->assertOk()->assertSee('Withdraw money')->assertSee('Cash for office rent');
    expect($page->viewData('totals')->all())->toBe(['GBP' => '1300.00'])
        ->and($page->viewData('counts')['unmatched_lines'])->toBe(1);
    $this->get(route('finance.bank-accounts.index'))->assertSee('GBP 1,300.00');

    // Importing the statement later does not take the same withdrawal off twice.
    $preview = $this->post(route('finance.bank-imports.preview'), ['bank_account_id' => $main->id, 'file' => statementCsv("Date,Details,Ref,Amount\n05/03/2026,ATM,CASH1,-200.00\n")]);
    $this->post(route('finance.bank-imports.store'), ['bank_account_id' => $main->id, 'token' => $preview->viewData('preview')['token'], 'original_name' => 's.csv', 'date' => 0, 'description' => 1, 'reference' => 2, 'amount' => 3, 'date_format' => 'd/m/Y', 'has_header' => '1'])
        ->assertSessionHas('toast.message', 'Imported 0 line(s), skipped 1 duplicate(s).');
    expect($balance())->toBe('1300.00');

    // Removing the withdrawal gives the money back.
    $this->delete(route('finance.bank-lines.destroy', BankStatementLine::query()->where('is_withdrawal', true)->value('id')))->assertSessionHasNoErrors();
    expect($balance())->toBe('1500.00');
})->group('REC-08');

test('an agent cannot withdraw from a bank', function () {
    $account = BankAccount::query()->create(['name' => 'Main account', 'currency' => 'GBP']);
    actingAsRole('agent');

    $this->assertDenied($this->post(route('finance.bank-withdrawals.store'), ['bank_account_id' => $account->id, 'line_date' => '2026-03-05', 'amount' => '10']));
    expect(BankStatementLine::query()->count())->toBe(0);
})->group('REC-08', 'SEC-08');
