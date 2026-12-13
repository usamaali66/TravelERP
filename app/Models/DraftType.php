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

    /** The customer's confirmation, written from the booking (see DraftLetter). */
    public const CONFIRMATION_FIELD = [
        'key' => 'confirmation', 'label' => 'Customer confirmation', 'type' => 'textarea', 'required' => false,
        'template' => 'I, {lead_passenger}, confirm that I agree that my issued ticket {eticket_numbers} is going to be changed and that the new travel dates are correct. Please change my ticket/tickets as per invoice {invoice_no}. My new travel date is {new_travel_dates}. I will pay my date change charges as per the mentioned invoice. Please re-issue my ticket with the new travel date and update me.',
    ];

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
     * @return list<array{key: string, label: string, type: string, required?: bool, options?: list<string>, prefill?: string, template?: string}>
     */
    public function fields(): array
    {
        return array_values($this->fields_schema ?? []);
    }
}
