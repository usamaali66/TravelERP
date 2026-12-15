<?php

namespace App\Http\Requests;

use App\Enums\InquiryStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Add inquiry" and "Edit inquiry". A new inquiry needs the client, mobile number, route and departure date;
 * an edit only checks what was sent, because website inquiries may arrive without a phone or a route.
 */
class SaveInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        $creating = $this->route('id') === null;
        $needed = $creating ? ['required'] : ['sometimes', 'nullable'];

        return [
            'inquiry_date' => [...($creating ? ['required'] : ['sometimes', 'required']), 'date', 'before_or_equal:'.company_today()->toDateString()],
            'name' => [...($creating ? ['required'] : ['sometimes', 'required']), 'string', 'max:150'],
            'phone' => [...$needed, 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'departure' => [...$needed, 'string', 'max:120'],
            'destination' => [...$needed, 'string', 'max:120'],
            'departure_date' => [...$needed, 'date'],
            'return_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:departure_date'],
            'passengers_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:99'],
            'message' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(InquiryStatus::class)],
            'assigned_to' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'inquiry_date' => 'date',
            'name' => 'client name',
            'phone' => 'mobile number',
            'passengers_count' => 'number of passengers',
            'message' => 'comments',
            'status' => 'stage',
            'assigned_to' => 'assigned to',
        ];
    }
}
