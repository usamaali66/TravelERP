<?php

namespace App\Http\Controllers\People;

use App\Enums\PenaltyTarget;
use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveRestrictionRuleRequest;
use App\Models\Currency;
use App\Models\RestrictionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * @extends ResourceController<RestrictionRule>
 */
class RestrictionRuleController extends ResourceController
{
    protected string $model = RestrictionRule::class;

    protected string $routeBase = 'people.restrictions';

    protected string $feature = 'restriction';

    protected string $singular = 'Rule';

    protected string $plural = 'Restriction rules';

    protected string $request = SaveRestrictionRuleRequest::class;

    protected array $sortable = ['name', 'default_amount', 'penalties_count'];

    protected function query(Request $request): Builder
    {
        return RestrictionRule::query()->withCount('penalties');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Rule', 'sort' => true],
            ['key' => 'applies_to', 'label' => 'Applies to', 'value' => fn (RestrictionRule $r): string => $r->applies_to->label()],
            ['key' => 'default_amount', 'label' => 'Default amount', 'value' => fn (RestrictionRule $r): string => money($r->default_amount, $r->currency, $r->currency === 'PKR' ? 0 : 2)],
            ['key' => 'penalties_count', 'label' => 'Penalties', 'sort' => true],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'active'],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'label' => 'Rule name', 'required' => true],
            ['name' => 'applies_to', 'label' => 'Applies to', 'type' => 'select', 'required' => true, 'placeholder' => false,
                'options' => collect(PenaltyTarget::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()],
            ['name' => 'default_amount', 'label' => 'Default amount', 'type' => 'money', 'required' => true],
            ['name' => 'currency', 'label' => 'Currency', 'type' => 'select', 'required' => true, 'placeholder' => false, 'default' => 'PKR',
                'options' => array_combine(Currency::codes(), Currency::codes())],
            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea'],
            ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => true, 'full' => true],
        ];
    }

    protected function prepare(array $data, ?Model $record): array
    {
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }

    protected function deleteBlocker(Model $record): ?string
    {
        $count = $record->penalties()->count();

        return $count > 0 ? "This rule is used by {$count} penalt".($count === 1 ? 'y' : 'ies').'. Deactivate it instead.' : null;
    }
}
