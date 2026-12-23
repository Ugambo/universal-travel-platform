<?php

namespace App\Modules\Bookings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublicBookingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'package_slug' => ['nullable', 'string', 'max:150'],
            'service_key' => ['required_without:package_slug', 'nullable', 'string', 'max:50'],
            'destination_text' => ['nullable', 'string', 'max:200'],
            'travel_date' => ['nullable', 'date', 'after_or_equal:today'],
            'return_date' => ['nullable', 'date', 'after_or_equal:travel_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:50'],
            'children' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'infants' => ['sometimes', 'integer', 'min:0', 'max:20', 'lte:adults'],
            'special_requests' => ['nullable', 'string', 'max:3000'],
            'details' => ['nullable', 'array'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'locale' => ['sometimes', 'nullable', 'string', 'in:en,ha'],
            'website' => ['nullable', 'max:0'], // honeypot
        ];
    }

    public function messages(): array
    {
        return ['infants.lte' => 'Each infant must travel with an adult.'];
    }
}
