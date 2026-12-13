<?php

use App\Models\DraftType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives the existing date-change draft the customer's ready-written confirmation letter.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->changeFields(fn (array $fields): array => [...$fields, DraftType::CONFIRMATION_FIELD]);
    }

    public function down(): void
    {
        $this->changeFields(fn (array $fields): array => $fields);
    }

    /**
     * @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $change
     */
    private function changeFields(callable $change): void
    {
        $type = DB::table('draft_types')->where('slug', DraftType::DATE_CHANGE)->first();

        if ($type === null) {
            return;
        }

        $fields = array_values(array_filter(
            json_decode((string) $type->fields_schema, true) ?: [],
            fn (array $field): bool => $field['key'] !== DraftType::CONFIRMATION_FIELD['key'],
        ));

        DB::table('draft_types')->where('id', $type->id)->update(['fields_schema' => json_encode($change($fields))]);
    }
};
