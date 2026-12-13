<?php

use App\Enums\BookingStage;
use App\Models\Booking;
use App\Models\ExchangeRate;
use App\Models\Supplier;
use App\Models\SupplierCost;
use App\Models\SupplierPayment;
use App\Services\Ledger\LedgerService;

/*
| Weekly ticket costs (supplier ledger): consolidators are paid once a week.
*/

/**
 * A ticket of GBP 300 issued on the given day.
 */
function issuedTicket(Supplier $supplier, string $day, array $attributes = []): Booking
{
    return Booking::factory()->stage(BookingStage::Issued)->create(['supplier_id' => $supplier->id, 'issued_at' => $day.' 12:00:00', ...$attributes]);
}

test('the week lists the tickets issued Monday to Sunday and the costs added by hand', function () {
    $supplier = Supplier::factory()->create(['name' => 'Sky Consolidators']);
    issuedTicket($supplier, '2026-03-02', ['invoice_no' => 'YFHL801']);
    issuedTicket($supplier, '2026-03-08', ['invoice_no' => 'YFHL802']);
    issuedTicket($supplier, '2026-03-09', ['invoice_no' => 'YFHL803']);
    issuedTicket($supplier, '2026-02-20', ['invoice_no' => 'YFHL800']);
    Booking::factory()->create(['supplier_id' => $supplier->id, 'invoice_no' => 'YFHL804']);
    actingAsRole('creator');

    $this->post(route('finance.ledger-costs.store'), ['supplier_id' => $supplier->id, 'cost_date' => '2026-03-04', 'ticket_ref' => '157-555', 'amount' => '120.50', 'currency' => 'GBP'])
        ->assertSessionHasNoErrors()->assertRedirect(route('finance.ledger.weekly', ['week' => '2026-03-04']));

    // Any day of the week opens the same week.
    $page = $this->get(route('finance.ledger.weekly', ['week' => '2026-03-05']))->assertOk()
        ->assertSee('Sky Consolidators')->assertSee('YFHL801')->assertSee('YFHL802')->assertSee('157-555')
        ->assertDontSee('YFHL800')->assertDontSee('YFHL803')->assertDontSee('YFHL804');
    expect($page->viewData('unpaid'))->toBe('720.50')
        ->and($page->viewData('before'))->toMatchArray(['count' => 1, 'total' => '300.00'])
        ->and($page->viewData('before')['oldest']->toDateString())->toBe('2026-02-16');
})->group('LDG-08');

test('marking tickets as paid records one supplier payment and the ledger follows', function () {
    $supplier = Supplier::factory()->create();
    $first = issuedTicket($supplier, '2026-03-02');
    $later = issuedTicket($supplier, '2026-03-03');
    $cost = SupplierCost::factory()->create(['supplier_id' => $supplier->id, 'cost_date' => '2026-03-04', 'amount' => '120.50', 'amount_gbp' => '120.50']);
    actingAsRole('creator');
    $balance = fn (): string => app(LedgerService::class)->summary()->firstWhere('supplier.id', $supplier->id)['balance'];
    $pay = ['supplier_id' => $supplier->id, 'week' => '2026-03-02', 'bookings' => [$first->id], 'costs' => [$cost->id], 'paid_on' => '2026-03-09', 'method' => 'bank_transfer', 'reference' => 'WK10'];
    expect($balance())->toBe('720.50');

    $this->post(route('finance.ledger.weekly-pay'), $pay)->assertSessionHasNoErrors();

    $payment = SupplierPayment::query()->sole();
    expect($payment->amount)->toBe('420.50')
        ->and($payment->reference)->toBe('WK10')
        ->and($payment->bookings->modelKeys())->toBe([$first->id])
        ->and($cost->fresh()->isPaid())->toBeTrue()
        ->and($balance())->toBe('300.00')
        ->and($this->get(route('finance.ledger.weekly', ['week' => '2026-03-02']))->assertSee('Paid '.fmt_date('2026-03-09'))->viewData('unpaid'))->toBe('300.00');

    // The same ticket is never paid twice, and an empty choice pays nothing.
    $this->post(route('finance.ledger.weekly-pay'), $pay)->assertSessionHasErrors('items');
    $this->post(route('finance.ledger.weekly-pay'), [...$pay, 'bookings' => [], 'costs' => []])->assertSessionHasErrors('items');
    expect(SupplierPayment::query()->count())->toBe(1);

    // A paid cost is locked until its payment is deleted; then everything is open again.
    $this->delete(route('finance.ledger-costs.destroy', $cost->id))->assertSessionHasErrors('amount');
    $this->delete(route('finance.ledger-payments.destroy', $payment->id))->assertSessionHasNoErrors();
    expect($cost->fresh()->isPaid())->toBeFalse()->and($balance())->toBe('720.50');

    $this->delete(route('finance.ledger-costs.destroy', $cost->id))->assertSessionHasNoErrors();
    expect($balance())->toBe('600.00')->and($later->supplierPayments()->count())->toBe(0);
})->group('LDG-08', 'LDG-09');

test('tickets in two currencies are paid with one payment each', function () {
    ExchangeRate::query()->create(['currency_code' => 'PKR', 'rate_to_gbp' => '0.0028', 'effective_date' => '2026-01-01']);
    $supplier = Supplier::factory()->create();
    $pounds = SupplierCost::factory()->create(['supplier_id' => $supplier->id, 'cost_date' => '2026-03-04']);
    actingAsRole('creator');
    $this->post(route('finance.ledger-costs.store'), ['supplier_id' => $supplier->id, 'cost_date' => '2026-03-04', 'ticket_ref' => 'PK1', 'amount' => '100000', 'currency' => 'PKR'])->assertSessionHasNoErrors();
    $rupees = SupplierCost::query()->where('currency', 'PKR')->sole();
    expect($rupees->amount_gbp)->toBe('280.00');

    $this->post(route('finance.ledger.weekly-pay'), ['supplier_id' => $supplier->id, 'costs' => [$pounds->id, $rupees->id], 'paid_on' => '2026-03-09'])->assertSessionHasNoErrors();

    expect(SupplierPayment::query()->orderBy('currency')->pluck('amount', 'currency')->all())->toBe(['GBP' => '300.00', 'PKR' => '100000.00']);
})->group('LDG-09');

test('tickets of another supplier cannot be paid with this supplier', function () {
    $supplier = Supplier::factory()->create();
    $foreign = SupplierCost::factory()->create();
    actingAsRole('creator');

    $this->post(route('finance.ledger.weekly-pay'), ['supplier_id' => $supplier->id, 'costs' => [$foreign->id], 'paid_on' => '2026-03-09'])->assertSessionHasErrors('items');
    expect(SupplierPayment::query()->count())->toBe(0);

    actingAsRole('agent');
    $this->assertDenied($this->get(route('finance.ledger.weekly')));
})->group('LDG-09', 'ROL-08');

test('each unpaid ticket has its own mark as paid button that pays that ticket only', function () {
    $supplier = Supplier::factory()->create();
    $first = issuedTicket($supplier, '2026-03-02', ['invoice_no' => 'YFHL901']);
    issuedTicket($supplier, '2026-03-03', ['invoice_no' => 'YFHL902']);
    actingAsRole('creator');

    $this->get(route('finance.ledger.weekly', ['week' => '2026-03-02']))->assertOk()
        ->assertSee('name="only" value="bookings:'.$first->id.'"', false)->assertSee('Mark YFHL902 as paid');

    // Both tickets are still ticked in the form; the row button pays only its own.
    $this->post(route('finance.ledger.weekly-pay'), [
        'supplier_id' => $supplier->id, 'week' => '2026-03-02', 'bookings' => $supplier->bookings()->pluck('id')->all(),
        'only' => 'bookings:'.$first->id, 'paid_on' => '2026-03-09',
    ])->assertSessionHasNoErrors();

    expect(SupplierPayment::query()->sole()->bookings->modelKeys())->toBe([$first->id]);
})->group('LDG-09');

test('the ledger tables are filtered by a calendar date range', function () {
    $supplier = Supplier::factory()->create(['name' => 'Range Air']);
    issuedTicket($supplier, '2026-03-02', ['invoice_no' => 'YFHL911']);
    issuedTicket($supplier, '2026-03-20', ['invoice_no' => 'YFHL912']);
    actingAsRole('creator');
    foreach (['2026-03-05' => 'PAY-MARCH', '2026-04-05' => 'PAY-APRIL'] as $day => $reference) {
        $this->post(route('finance.ledger-payments.store'), ['supplier_id' => $supplier->id, 'paid_on' => $day, 'amount' => '100', 'currency' => 'GBP', 'reference' => $reference])->assertSessionHasNoErrors();
    }

    // The summary shows only what happened in the chosen dates.
    $rows = $this->get(route('finance.ledger.index', ['from' => '2026-04-01', 'to' => '2026-04-30']))->assertOk()->assertSee('Balance for these dates')->viewData('rows');
    expect($rows->firstWhere('supplier.id', $supplier->id)['paid'])->toBe('100.00');

    // The weekly page takes any range, across weeks.
    $this->get(route('finance.ledger.weekly', ['from' => '2026-03-15', 'to' => '2026-03-25']))->assertOk()->assertSee('YFHL912')->assertDontSee('YFHL911');

    // Payments and adjustments on a statement each have their own dates.
    $payments = $this->get(route('finance.ledger.statement', ['supplier' => $supplier->id, 'pay_from' => '2026-04-01']))->assertOk()->viewData('payments');
    expect($payments->pluck('reference')->all())->toBe(['PAY-APRIL']);
})->group('LDG-10');

test('each unpaid row of a supplier statement can be marked as paid, issued or not', function () {
    $supplier = Supplier::factory()->create();
    $booking = Booking::factory()->create(['supplier_id' => $supplier->id, 'invoice_no' => 'YFHL921', 'supplier_cost_amount' => '300.00', 'supplier_cost_gbp' => '300.00', 'issued_at' => null]);
    $cost = SupplierCost::factory()->create(['supplier_id' => $supplier->id, 'cost_date' => company_today(), 'amount' => '50.00', 'amount_gbp' => '50.00']);
    actingAsRole('creator');
    $statement = route('finance.ledger.statement', $supplier->id);

    $this->get($statement)->assertOk()->assertSee('value="bookings:'.$booking->id.'"', false)->assertSee('value="costs:'.$cost->id.'"', false);

    $this->post(route('finance.ledger.statement-pay', $supplier->id), ['only' => 'bookings:'.$booking->id, 'paid_on' => '2026-03-09', 'reference' => 'ST1'])
        ->assertSessionHasNoErrors()->assertRedirect($statement.'#line-bookings-'.$booking->id);

    $payment = SupplierPayment::query()->sole();
    expect($payment->amount)->toBe('300.00')->and($payment->reference)->toBe('ST1')->and($payment->bookings->modelKeys())->toBe([$booking->id]);
    $this->get($statement)->assertSee('Paid '.fmt_date('2026-03-09'))->assertDontSee('value="bookings:'.$booking->id.'"', false);

    // Never twice, and not for someone without the right.
    $this->post(route('finance.ledger.statement-pay', $supplier->id), ['only' => 'bookings:'.$booking->id, 'paid_on' => '2026-03-09'])->assertSessionHasErrors('items');
    actingAsRole('agent');
    $this->assertDenied($this->post(route('finance.ledger.statement-pay', $supplier->id), ['only' => 'costs:'.$cost->id, 'paid_on' => '2026-03-09']));
    expect(SupplierPayment::query()->count())->toBe(1);
})->group('LDG-09');
