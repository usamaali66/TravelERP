<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class StorePublicInquiryRequest extends FormRequest
{
    /**
     * The website must send the shared key. An unset key on the server refuses everything.
     */
    public function authorize(): bool
    {
        $expected = (string) config('yourflights.inquiry_api_key');
        $given = (string) $this->header('X-Inquiry-Key');

        return $expected !== '' && $given !== '' && hash_equals($expected, $given);
    }

    protected function failedAuthorization(): never
    {
        throw new AuthorizationException('Invalid or missing inquiry key.');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'message' => ['nullable', 'string', 'max:5000'],
            'source_url' => ['nullable', 'url', 'max:500'],
            'departure' => ['nullable', 'string', 'max:120'],
            'destination' => ['nullable', 'string', 'max:120'],
            'departure_date' => ['nullable', 'date'],
            'return_date' => ['nullable', 'date'],
            'passengers_count' => ['nullable', 'integer', 'min:1', 'max:99'],
        ];
    }
}
