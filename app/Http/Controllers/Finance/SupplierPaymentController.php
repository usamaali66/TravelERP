<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Ledger\LedgerService;
use App\Support\Lookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupplierPaymentController extends Controller
{
    public function __construct(private readonly LedgerService $ledger) {}

    public function create(Request $request): View
    {
        $supplier = Supplier::query()->findOrFail($request->integer('supplier'));

        return $this->form($supplier, new SupplierPayment(['currency' => $supplier->billing_currency, 'paid_on' => company_today()]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
        $this->ledger->recordPayment($supplier, $data, $data['bookings'] ?? [], $this->user());

        return $this->done('finance.ledger.statement', 'Supplier payment recorded', ['supplier' => $supplier->id]);
    }

    public function edit(int $id): View
    {
        $payment = SupplierPayment::query()->with('bookings')->findOrFail($id);

        return $this->form($payment->supplier, $payment);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $payment = SupplierPayment::query()->findOrFail($id);
        $data = $this->validated($request);
        $this->ledger->recordPayment($payment->supplier, $data, $data['bookings'] ?? [], $this->user(), $payment);

        return $this->done('finance.ledger.statement', 'Supplier payment updated', ['supplier' => $payment->supplier_id]);
    }

    public function delete(int $id): View
    {
        $payment = SupplierPayment::query()->findOrFail($id);

        return view('crud.delete', [
            'routeBase' => 'finance.ledger-payments', 'singular' => 'Supplier payment', 'plural' => 'Supplier ledger', 'titleAttribute' => 'id',
            'record' => $payment, 'blocked' => null,
            'indexUrl' => route('finance.ledger.index'),
            'cancelUrl' => route('finance.ledger.statement', $payment->supplier_id),
            'summary' => ['Supplier' => $payment->supplier->name, 'Amount' => money($payment->amount, $payment->currency), 'Date' => fmt_date($payment->paid_on), 'Reference' => (string) $payment->reference, 'What happens' => 'The bookings and ticket costs it paid are unpaid again.'.($payment->bank_line_id ? ' The money goes back onto the bank balance.' : '')],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $payment = SupplierPayment::query()->findOrFail($id);
        $supplierId = $payment->supplier_id;
        $this->ledger->deletePayment($payment);

        return $this->done('finance.ledger.statement', 'Supplier payment deleted', ['supplier' => $supplierId]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'paid_on' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'currency' => ['required', Rule::in(Currency::codes())],
            'method' => ['nullable', Rule::in(Lookup::keys('payment_methods'))],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'bookings' => ['nullable', 'array'],
            'bookings.*' => ['integer'],
        ]);
    }

    private function form(Supplier $supplier, SupplierPayment $payment): View
    {
        return view('finance.ledger.payment', [
            'supplier' => $supplier,
            'payment' => $payment,
            'currencies' => Currency::codes(),
            'methods' => Lookup::options('payment_methods', $payment->method),
            // Older bookings this payment already settles stay in the list, so saving the form does not unlink them.
            'bookings' => Booking::query()->where('supplier_id', $supplier->id)->latest()->limit(200)->get()->merge($payment->bookings),
            'selected' => $payment->exists ? $payment->bookings->pluck('id')->all() : [],
        ]);
    }
}
