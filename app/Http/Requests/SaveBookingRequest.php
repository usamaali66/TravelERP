<?php

namespace App\Http\Requests;

use App\Enums\PaymentType;
use App\Enums\StopoverType;
use App\Models\Currency;
use App\Services\Documents\DocumentService;
use App\Support\Lookup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The booking form (section 9.2). Required rules are enforced here; figures are recomputed by
 * BookingService, so totals sent by the browser are ignored.
 */
class SaveBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $passengers = array_values(array_filter((array) $this->input('passengers', []), 'is_array'));

        $this->merge([
            'passengers' => $passengers,
            'supplier_cost_currency' => strtoupper((string) $this->input('supplier_cost_currency', 'GBP')),
            'airline_segments' => $this->filled('airline_segments') ? str_replace("\r\n", "\n", (string) $this->input('airline_segments')) : null,
        ]);
    }

    /**
     * @return array<string, list<ValidationRule|string>|string>
     */
    public function rules(): array
    {
        $creating = $this->route('id') === null;
        $titles = Lookup::keys('titles');
        $file = DocumentService::fileRules();

        return [
            // Part 1: customer and flight
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'title' => ['required', Rule::in($titles)],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['required', 'email', 'max:255'],
            'post_code' => ['nullable', 'string', 'max:20'],
            'airline_id' => ['required', 'integer', Rule::exists('airlines', 'id')],
            'departure_airport' => ['required', 'string', 'max:120'],
            'destination' => ['required', 'string', 'max:120'],
            'departure_date' => ['required', 'date'],
            'flight_type' => ['required', Rule::in(Lookup::keys('flight_types'))],
            'return_date' => ['nullable', 'required_if:flight_type,round', 'date', 'after_or_equal:departure_date'],
            'pnr' => ['required', 'string', 'max:40'],
            'vendor_locator' => ['nullable', 'string', 'max:60'],
            'baggage' => ['nullable', 'string', 'max:120'],
            'agent_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'booking_class' => ['required', Rule::in(Lookup::keys('booking_classes'))],
            'stopover_type' => ['required', Rule::enum(StopoverType::class)],
            'stopover_detail' => ['nullable', 'required_if:stopover_type,with_stop', 'string', 'max:255'],
            'passengers_count' => ['required', 'integer', 'min:1', 'max:20'],
            'inquiry_id' => ['nullable', 'integer', Rule::exists('inquiries', 'id')],

            // Part 2: passengers (one block per passenger)
            'passengers' => ['required', 'array', 'min:1', 'max:20'],
            'passengers.*.title' => ['required', Rule::in($titles)],
            'passengers.*.first_name' => ['required', 'string', 'max:80'],
            'passengers.*.middle_name' => ['nullable', 'string', 'max:80'],
            'passengers.*.surname' => ['required', 'string', 'max:80'],
            'passengers.*.date_of_birth' => ['required', 'date', 'before:'.company_today()->toDateString()],
            'passengers.*.fare' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'passengers.*.admin_fees' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'passengers.*.additional_taxes' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'passengers.*.eticket_number' => ['nullable', 'string', 'max:40'],
            'passengers.*.card_charges_deduction' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'passengers.*.payment_received_from_card' => ['nullable', 'numeric', 'min:0', 'max:9999999'],

            // Part 3: supplier cost (converted to GBP on the server)
            'supplier_cost_amount' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'supplier_cost_currency' => ['required', Rule::in(Currency::codes())],
            'exchange_rate_override' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'exchange_rate_override_reason' => ['nullable', 'string', 'max:255'],

            // Parts 4 and 5
            'flight_details' => ['nullable', 'string', 'max:200000'],
            'airline_segments' => ['nullable', 'string', 'max:50000'],

            // Part 6: payment
            'payment_method' => ['required', Rule::in(Lookup::keys('payment_methods'))],
            'payment_source' => [$creating ? 'required' : 'nullable', Rule::in(Lookup::keys('payment_sources'))],
            'payment_type' => ['required', Rule::enum(PaymentType::class)],
            'received_now' => [$creating ? 'required' : 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'due_date' => ['nullable', 'required_if:payment_type,partial', 'date', ...($creating ? ['after_or_equal:'.company_today()->toDateString()] : [])],

            // Part 7: documents
            'passports' => ['nullable', 'array', 'max:20'],
            'passports.*' => $file,
            'documents' => ['nullable', 'array', 'max:20'],
            'documents.*' => $file,
            'documents_category' => ['nullable', 'required_with:documents', Rule::in(Lookup::keys('document_categories'))],
        ];
    }

    /**
     * Passenger blocks must match the passenger count.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                if ((int) $this->input('passengers_count') !== count((array) $this->input('passengers', []))) {
                    $validator->errors()->add('passengers_count', 'The number of passenger blocks must match the passenger count.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'return_date.required_if' => 'A return date is required for a Round trip.',
            'stopover_detail.required_if' => 'Describe the stop (place and waiting time).',
            'due_date.required_if' => 'A partial payment needs a due date.',
            'due_date.after_or_equal' => 'The due date must be today or later.',
            'passengers.*.date_of_birth.before' => 'The date of birth must be in the past.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'supplier', 'agent_id' => 'agent', 'airline_id' => 'airline', 'pnr' => 'PNR',
            'passengers.*.first_name' => 'first name', 'passengers.*.surname' => 'surname',
            'passengers.*.date_of_birth' => 'date of birth', 'passengers.*.fare' => 'fare', 'passengers.*.title' => 'title',
        ];
    }
}
