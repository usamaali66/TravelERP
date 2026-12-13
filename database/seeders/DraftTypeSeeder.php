<?php

namespace Database\Seeders;

use App\Models\DraftType;
use Illuminate\Database\Seeder;

class DraftTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            DraftType::DATE_CHANGE => ['Date change draft', [
                ['key' => 'old_departure_date', 'label' => 'Old departure date', 'type' => 'date', 'required' => true],
                ['key' => 'old_return_date', 'label' => 'Old return date', 'type' => 'date', 'required' => false],
                ['key' => 'new_departure_date', 'label' => 'New departure date', 'type' => 'date', 'required' => true],
                ['key' => 'new_return_date', 'label' => 'New return date', 'type' => 'date', 'required' => false],
                ['key' => 'fare_difference', 'label' => 'Fare difference', 'type' => 'number', 'required' => false],
                ['key' => 'change_fee', 'label' => 'Change fee', 'type' => 'number', 'required' => false],
                DraftType::CONFIRMATION_FIELD,
                ['key' => 'supplier_reply', 'label' => 'Supplier reply', 'type' => 'textarea', 'required' => false],
                ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'required' => false],
            ]],
            'e-ticket' => ['E-ticket draft', [
                ['key' => 'passenger_names', 'label' => 'Passenger names', 'type' => 'textarea', 'required' => true],
                ['key' => 'eticket_numbers', 'label' => 'E-ticket numbers', 'type' => 'textarea', 'required' => false],
                ['key' => 'flight_segments', 'label' => 'Flight segments', 'type' => 'textarea', 'required' => false, 'prefill' => 'airline_segments'],
                ['key' => 'baggage', 'label' => 'Baggage', 'type' => 'text', 'required' => false],
                ['key' => 'issue_date', 'label' => 'Issue date', 'type' => 'date', 'required' => false],
                ['key' => 'eticket_file', 'label' => 'Attached e-ticket file', 'type' => 'file', 'required' => false],
                ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'required' => false],
            ]],
        ];

        foreach ($types as $slug => [$name, $schema]) {
            DraftType::withoutEvents(fn () => DraftType::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'fields_schema' => $schema, 'is_active' => true]
            ));
        }
    }
}
