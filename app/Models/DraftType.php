<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DraftType extends BaseModel
{
    use Auditable, HasFactory;

    /** The seeded type whose "Apply" updates the booking dates. */
    public const DATE_CHANGE = 'date-change';

    public const FIELD_TYPES = ['text', 'textarea', 'date', 'number', 'select', 'file'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields_schema' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<BookingDraft, $this> */
    public function drafts(): HasMany
    {
        return $this->hasMany(BookingDraft::class);
    }

    public function isDateChange(): bool
    {
        return $this->slug === self::DATE_CHANGE;
    }

    /**
     * @return list<array{key: string, label: string, type: string, required?: bool, options?: list<string>, prefill?: string}>
     */
    public function fields(): array
    {
        return array_values($this->fields_schema ?? []);
    }
}
