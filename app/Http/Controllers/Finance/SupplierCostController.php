<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Supplier;
use App\Models\SupplierCost;
use App\Services\Ledger\WeeklyCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ticket costs typed by hand. A paid cost is locked: delete its supplier payment first.
 */
class SupplierCostController extends Controller
{
    private const LOCKED = 'This cost is already paid. Delete the supplier payment first; the cost is then unpaid again.';

    public function __construct(private readonly WeeklyCostService $weekly) {}

    public function create(Request $request): View
    {
        $supplier = $request->filled('supplier') ? Supplier::query()->find($request->integer('supplier')) : null;
        $monday = WeeklyCostController::monday($request->query('week'));
        $today = company_today();

        return $this->form(new SupplierCost([
            'supplier_id' => $supplier?->id,
            'currency' => $supplier->billing_currency ?? 'GBP',
            'cost_date' => WeeklyCostController::monday($today->toDateString())->isSameDay($monday) ? $today : $monday,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->backToWeek($this->weekly->saveCost($this->validated($request), $this->user()), 'Ticket cost added');
    }

    public function edit(int $id): View
    {
        return $this->form(SupplierCost::query()->findOrFail($id));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $cost = $this->unpaid($id);

        return $this->backToWeek($this->weekly->saveCost($this->validated($request), $this->user(), $cost), 'Ticket cost updated');
    }

    public function delete(int $id): View
    {
        $cost = SupplierCost::query()->with('supplier')->findOrFail($id);
        $week = route('finance.ledger.weekly', ['week' => $cost->cost_date->toDateString()]);

        return view('crud.delete', [
            'routeBase' => 'finance.ledger-costs', 'singular' => 'Ticket cost', 'plural' => 'Weekly ticket costs', 'titleAttribute' => 'ticket_ref',
            'record' => $cost, 'blocked' => $cost->isPaid() ? self::LOCKED : null,
            'indexUrl' => $week,
            'cancelUrl' => $week,
            'summary' => ['Supplier' => $cost->supplier->name, 'Ticket' => $cost->ticket_ref, 'Amount' => money($cost->amount, $cost->currency), 'Date' => fmt_date($cost->cost_date)],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $cost = $this->unpaid($id);
        $cost->delete();

        return $this->backToWeek($cost, 'Ticket cost deleted');
    }

    private function unpaid(int $id): SupplierCost
    {
        $cost = SupplierCost::query()->findOrFail($id);

        if ($cost->isPaid()) {
            throw ValidationException::withMessages(['amount' => self::LOCKED]);
        }

        return $cost;
    }

    private function backToWeek(SupplierCost $cost, string $message): RedirectResponse
    {
        return $this->done('finance.ledger.weekly', $message, ['week' => $cost->cost_date->toDateString()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'cost_date' => ['required', 'date'],
            'ticket_ref' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'currency' => ['required', Rule::in(Currency::codes())],
        ], [], ['ticket_ref' => 'ticket', 'cost_date' => 'date', 'supplier_id' => 'supplier']);
    }

    private function form(SupplierCost $cost): View
    {
        return view('finance.ledger.cost', [
            'cost' => $cost,
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
            'currencies' => Currency::codes(),
        ]);
    }
}
