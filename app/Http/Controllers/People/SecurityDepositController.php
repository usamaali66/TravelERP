<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\SecurityDeposit;
use App\Services\Payroll\SecurityDepositService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Security deposits: one account per employee (created with the user); the Creator pays back.
 */
class SecurityDepositController extends Controller
{
    public function __construct(private readonly SecurityDepositService $deposits) {}

    public function index(Request $request): View
    {
        $rows = SecurityDeposit::query()->with('user')
            ->whereHas('user', fn ($q) => $q->visibleTo($this->user(), 'security_deposit'))
            ->orderByDesc('balance')
            ->paginate($this->perPage($request));

        return view('people.securities.index', ['rows' => $rows]);
    }

    public function edit(int $id): View
    {
        $deposit = $this->find($id);

        return view('people.securities.edit', [
            'deposit' => $deposit->load('user'),
            'entries' => $deposit->entries()->orderByDesc('id')->get(),
        ]);
    }

    /**
     * Pay back: paid_total grows and the oldest months are marked cleared first.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $deposit = $this->find($id);
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], 'note' => ['nullable', 'string', 'max:255']]);

        $this->deposits->payBack($deposit, $data['amount'], $data['note'] ?? null, $this->user());

        return redirect()->route('people.securities.edit', $deposit->id)->with('toast', ['type' => 'success', 'message' => 'Paid back '.money($data['amount'], 'PKR', 0)]);
    }

    private function find(int $id): SecurityDeposit
    {
        $deposit = SecurityDeposit::query()->with('user')->findOrFail($id);

        if ($deposit->user === null || ! $deposit->user->isVisibleTo($this->user(), 'security_deposit')) {
            $this->deny();
        }

        return $deposit;
    }
}
