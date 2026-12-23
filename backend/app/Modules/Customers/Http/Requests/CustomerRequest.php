<?php

namespace App\Modules\Customers\Http\Requests;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function rules(): array
    {
        $agencyId = app(TenantContext::class)->id();
        $customerId = $this->route('customer')?->getKey();
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'first_name' => [$required, 'string', 'max:100'],
            'last_name' => [$required, 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('customers', 'email')->where('agency_id', $agencyId)->ignore($customerId)->withoutTrashed()],
            'phone' => ['nullable', 'string', 'max:50'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'city' => ['nullable', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'nationality' => ['nullable', 'string', 'size:2', 'alpha'],
            'passport_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
            'nin' => ['nullable', 'string', 'regex:/^\d{11}$/'],
            'passport_expiry' => ['nullable', 'date'],
            'status' => ['sometimes', 'in:active,inactive'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['nin.regex' => 'A NIN is 11 digits.'];
    }
}
