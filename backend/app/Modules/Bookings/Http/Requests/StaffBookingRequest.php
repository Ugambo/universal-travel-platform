<?php

namespace App\Modules\Bookings\Http\Requests;

use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffBookingRequest extends FormRequest
{
    public function rules(): array
    {
        $agencyId = app(TenantContext::class)->id();
        $creating = $this->isMethod('post');

        return [
            'customer_id' => [$creating ? 'required' : 'prohibited', 'integer', Rule::exists('customers', 'id')->where('agency_id', $agencyId)->whereNull('deleted_at')],
            'package_id' => ['nullable', 'integer', Rule::exists('tour_packages', 'id')->where('agency_id', $agencyId)->whereNull('deleted_at')],
            'service_key' => ['nullable', Rule::in(array_keys(ServiceCatalog::all()))],
            'destination_text' => ['nullable', 'string', 'max:200'],
            'travel_date' => ['nullable', 'date'],
            'return_date' => ['nullable', 'date', 'after_or_equal:travel_date'],
            'adults' => [$creating ? 'required' : 'sometimes', 'integer', 'min:1', 'max:500'],
            'children' => ['sometimes', 'integer', 'min:0', 'max:500'],
            'infants' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'special_requests' => ['nullable', 'string', 'max:3000'],
            'details' => ['nullable', 'array'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('agency_user', 'user_id')->where('agency_id', $agencyId)->where('status', 'active')],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            'contact_name' => ['sometimes', 'string', 'max:200'],
            'contact_email' => ['sometimes', 'email:rfc', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'as_draft' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['assigned_to.exists' => 'Assign the booking to an active member of this agency.'];
    }
}
