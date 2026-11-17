<?php

namespace App\Http\Controllers\People;

use App\Enums\AdvanceStatus;
use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveAdvanceRequest;
use App\Models\Advance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Advances (money lent). Only one open advance per person; each slip deducts the monthly repayment once.
 *
 * @extends ResourceController<Advance>
 */
class AdvanceController extends ResourceController
{
    protected string $model = Advance::class;

    protected string $routeBase = 'people.advances';

    protected string $feature = 'advance';

    protected string $singular = 'Advance';

    protected string $plural = 'Advances';

    protected string $request = SaveAdvanceRequest::class;

    protected string $titleAttribute = 'id';

    protected array $search = [];

    protected array $sortable = ['given_on', 'amount', 'balance_remaining'];

    protected string $defaultSort = 'given_on';

    protected string $defaultDirection = 'desc';

    protected string $formHelp = 'Each salary slip deducts the monthly repayment once, until the balance is zero. A person can have only one open advance.';

    protected function query(Request $request): Builder
    {
        return Advance::query()->with('user')->withCount('repayments')
            ->whereHas('user', fn ($q) => $q->visibleTo($this->user(), 'advance'));
    }

    protected function filters(): array
    {
        return [['name' => 'status', 'label' => 'Status', 'options' => ['open' => 'Open', 'closed' => 'Closed']]];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'user.name', 'label' => 'Employee'],
            ['key' => 'given_on', 'label' => 'Given on', 'type' => 'date', 'sort' => true],
            ['key' => 'amount', 'label' => 'Amount', 'sort' => true, 'value' => fn (Advance $a): string => money($a->amount, 'PKR', 0)],
            ['key' => 'monthly_repayment', 'label' => 'Monthly', 'value' => fn (Advance $a): string => money($a->monthly_repayment, 'PKR', 0)],
            ['key' => 'balance_remaining', 'label' => 'Remaining', 'sort' => true, 'value' => fn (Advance $a): string => money($a->balance_remaining, 'PKR', 0)],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge', 'value' => fn (Advance $a): string => $a->status->label(), 'status' => fn (Advance $a): string => $a->status->badge()],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'user_id', 'label' => 'Employee', 'type' => 'select', 'required' => true,
                'options' => User::query()->active()->visibleTo($this->user(), 'advance')->orderBy('name')->pluck('name', 'id')->all(),
                'attributes' => $record ? ['disabled' => true] : []],
            ['name' => 'amount', 'label' => 'Amount (PKR)', 'type' => 'money', 'required' => true, 'attributes' => $record && $record->repayments()->exists() ? ['readonly' => true] : []],
            ['name' => 'monthly_repayment', 'label' => 'Monthly repayment (PKR)', 'type' => 'money', 'required' => true],
            ['name' => 'given_on', 'label' => 'Given on', 'type' => 'date', 'required' => true, 'default' => company_today()->toDateString()],
            ['name' => 'note', 'label' => 'Note', 'type' => 'textarea'],
        ];
    }

    protected function prepare(array $data, ?Model $record): array
    {
        if ($record === null) {
            $data['balance_remaining'] = $data['amount'];
            $data['status'] = AdvanceStatus::Open;
            $data['created_by'] = $this->user()->id;
        } else {
            unset($data['user_id']);
            if ($record->repayments()->exists()) {
                unset($data['amount']);
            } else {
                $data['balance_remaining'] = $data['amount'];
            }
        }

        return $data;
    }

    protected function deleteBlocker(Model $record): ?string
    {
        return $record->repayments()->exists() ? 'Salary slips already took repayments from this advance. Delete those slips first.' : null;
    }
}
