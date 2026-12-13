<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\ResourceController;
use App\Http\Requests\SaveDraftTypeRequest;
use App\Models\DraftType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Draft types are data: the Creator defines the fields of each type here.
 * Fields are written one per line as  key | Label | type | required  (type: text, textarea, date, number, select, file).
 *
 * @extends ResourceController<DraftType>
 */
class DraftTypeController extends ResourceController
{
    protected string $model = DraftType::class;

    protected string $routeBase = 'sales.draft-types';

    protected string $feature = 'draft_type';

    protected string $singular = 'Draft type';

    protected string $plural = 'Draft types';

    protected string $request = SaveDraftTypeRequest::class;

    protected array $sortable = ['name', 'drafts_count', 'created_at'];

    protected string $formHelp = 'One field per line: key | Label | type | required. Types: text, textarea, date, number, select, file. For a select add the choices after the type, separated by commas: status | Status | select:Yes,No | required. For a ready-written letter add template: and the text at the end; {lead_passenger}, {customer}, {eticket_numbers}, {invoice_no}, {pnr}, {route}, {new_travel_dates} and any field key in curly brackets are filled in.';

    protected function query(Request $request): Builder
    {
        return DraftType::query()->withCount('drafts');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Type', 'sort' => true],
            ['key' => 'slug', 'label' => 'Key'],
            ['key' => 'fields', 'label' => 'Fields', 'value' => fn (DraftType $row): string => (string) count($row->fields())],
            ['key' => 'drafts_count', 'label' => 'Drafts', 'sort' => true],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'active'],
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'label' => 'Name', 'required' => true, 'attributes' => ['maxlength' => 120]],
            ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'default' => true, 'hint' => 'Inactive types cannot be used for new drafts.'],
            ['name' => 'fields_text', 'label' => 'Fields', 'type' => 'textarea', 'required' => true, 'rows' => 10,
                'value' => old('fields_text', $record ? self::toText($record->fields()) : 'notes | Notes | textarea'),
                'attributes' => ['class' => 'mono']],
        ];
    }

    protected function prepare(array $data, ?Model $record): array
    {
        return [
            'name' => $data['name'],
            'slug' => $record->slug ?? $this->uniqueSlug($data['name']),
            'is_active' => (bool) ($data['is_active'] ?? false),
            'fields_schema' => SaveDraftTypeRequest::parse((string) $data['fields_text']),
        ];
    }

    protected function deleteBlocker(Model $record): ?string
    {
        if ($record->slug === DraftType::DATE_CHANGE) {
            return 'The date change draft type is needed to apply date changes to bookings. Deactivate it instead.';
        }

        $count = $record->drafts()->withTrashed()->count();

        return $count > 0 ? "This type is used by {$count} draft(s). Deactivate it instead." : null;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    public static function toText(array $fields): string
    {
        return collect($fields)->map(function (array $field): string {
            $type = $field['type'].(! empty($field['options']) ? ':'.implode(',', $field['options']) : '');
            $parts = [$field['key'], $field['label'], $type];
            if (! empty($field['required'])) {
                $parts[] = 'required';
            }
            if (! empty($field['prefill'])) {
                $parts[] = 'prefill:'.$field['prefill'];
            }
            if (! empty($field['template'])) {
                $parts[] = 'template:'.$field['template'];
            }

            return implode(' | ', $parts);
        })->implode("\n");
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'draft';
        $slug = $base;
        $n = 2;
        while (DraftType::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
