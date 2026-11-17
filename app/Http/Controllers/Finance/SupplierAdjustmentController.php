<?php

namespace App\Http\Controllers\Finance;

use App\Enums\AdjustmentDirection;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\Supplier;
use App\Models\SupplierAdjustment;
use App\Services\Ledger\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Refunds, credit notes and supplier penalties: they raise or lower what is owed to a supplier.
 */
class SupplierAdjustmentController extends Controller
{
    public function __construct(private readonly LedgerService $ledger) {}

    public function create(Request $request): View
    {
        $supplier = Supplier::query()->findOrFail($request->integer('supplier'));

        return $this->form($supplier, new SupplierAdjustment(['currency' => $supplier->billing_currency, 'adjusted_on' => company_today(), 'kind' => 'credit_note', 'direction' => AdjustmentDirection::Decrease]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
        $this->ledger->saveAdjustment($supplier, $data, $this->user());

        return $this->done('finance.ledger.statement', 'Adjustment added', ['supplier' => $supplier->id]);
    }

    public function edit(int $id): View
    {
        $adjustment = SupplierAdjustment::query()->findOrFail($id);

        return $this->form($adjustment->supplier, $adjustment);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $adjustment = SupplierAdjustment::query()->findOrFail($id);
        $this->ledger->saveAdjustment($adjustment->supplier, $this->validated($request), $this->user(), $adjustment);

        return $this->done('finance.ledger.statement', 'Adjustment updated', ['supplier' => $adjustment->supplier_id]);
    }

    public function delete(int $id): View
    {
        $adjustment = SupplierAdjustment::query()->findOrFail($id);

        return view('crud.delete', [
            'routeBase' => 'finance.ledger-adjustments', 'singular' => 'Adjustment', 'plural' => 'Supplier ledger', 'titleAttribute' => 'id',
            'record' => $adjustment, 'blocked' => null,
            'indexUrl' => route('finance.ledger.index'),
            'cancelUrl' => route('finance.ledger.statement', $adjustment->supplier_id),
            'summary' => ['Supplier' => $adjustment->supplier->name, 'Kind' => $adjustment->kindLabel(), 'Amount' => money($adjustment->amount, $adjustment->currency), 'Effect' => $adjustment->direction->label()],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $adjustment = SupplierAdjustment::query()->findOrFail($id);
        $supplierId = $adjustment->supplier_id;
        $adjustment->delete();

        return $this->done('finance.ledger.statement', 'Adjustment deleted', ['supplier' => $supplierId]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')],
            'adjusted_on' => ['required', 'date'],
            'kind' => ['required', Rule::in(array_keys(SupplierAdjustment::KINDS))],
            'direction' => ['required', Rule::enum(AdjustmentDirection::class)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'currency' => ['required', Rule::in(Currency::codes())],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function form(Supplier $supplier, SupplierAdjustment $adjustment): View
    {
        return view('finance.ledger.adjustment', [
            'supplier' => $supplier,
            'adjustment' => $adjustment,
            'currencies' => Currency::codes(),
            'bookings' => Booking::query()->where('supplier_id', $supplier->id)->latest()->limit(200)->get()->mapWithKeys(fn (Booking $b) => [$b->id => $b->invoice_no.' · '.$b->customer_name]),
        ]);
    }
}
