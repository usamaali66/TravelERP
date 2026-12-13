<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveBankAccountRequest;
use App\Models\BankAccount;
use App\Models\Currency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * @extends ResourceController<BankAccount>
 */
class BankAccountController extends ResourceController
{
    protected string $model = BankAccount::class;

    protected string $routeBase = 'finance.bank-accounts';

    protected string $feature = 'bank_reconciliation';

    protected string $singular = 'Bank account';

    protected string $plural = 'Bank accounts';

    protected string $request = SaveBankAccountRequest::class;

    protected array $search = ['name', 'bank'];

    protected array $sortable = ['name', 'lines_count'];

    protected string $formHelp = 'Only the last 4 digits of the account number are stored.';

    protected function query(Request $request): Builder
    {
        return BankAccount::query()->withCount('lines')->withTotals();
    }

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Account', 'sort' => true],
            ['key' => 'bank', 'label' => 'Bank'],
            ['key' => 'currency', 'label' => 'Currency'],
            ['key' => 'last4', 'label' => 'Last 4', 'value' => fn (BankAccount $a): string => $a->last4 ? '••'.$a->last4 : '—'],
            ['key' => 'lines_count', 'label' => 'Statement lines', 'sort' => true],
            ['key' => 'balance', 'label' => 'Balance', 'value' => fn (BankAccount $a): string => money($a->balance(), $a->currency)],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'active'],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'label' => 'Account name', 'required' => true],
            ['name' => 'bank', 'label' => 'Bank'],
            ['name' => 'currency', 'label' => 'Currency', 'type' => 'select', 'required' => true, 'placeholder' => false, 'default' => 'GBP', 'options' => array_combine(Currency::codes(), Currency::codes())],
            ['name' => 'last4', 'label' => 'Last 4 digits', 'attributes' => ['maxlength' => 4, 'inputmode' => 'numeric']],
            ['name' => 'opening_balance', 'label' => 'Opening balance', 'type' => 'number', 'default' => '0', 'attributes' => ['step' => '0.01'], 'hint' => 'What was in the account before its first statement line here.'],
            ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => true, 'full' => true],
        ];
    }

    protected function prepare(array $data, ?Model $record): array
    {
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $data['opening_balance'] = $data['opening_balance'] ?? 0;

        return $data;
    }

    protected function deleteBlocker(Model $record): ?string
    {
        return $record->lines()->exists() ? 'This account has statement lines. Deactivate it instead.' : null;
    }
}
