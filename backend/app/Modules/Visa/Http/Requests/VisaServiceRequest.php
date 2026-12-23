<?php

namespace App\Modules\Visa\Http\Requests;

use App\Modules\Visa\Support\VisaCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VisaServiceRequest extends FormRequest
{
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999'];

        return [
            'name' => [$req, 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'country_code' => [$req, 'string', 'size:2', 'alpha'],
            'visa_category' => [$req, Rule::in(array_keys(VisaCatalog::CATEGORIES))],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'requirements' => ['nullable', 'array', 'max:30'],
            'requirements.*.label' => ['required', 'string', 'max:200'],
            'requirements.*.description' => ['nullable', 'string', 'max:1000'],
            'requirements.*.required' => ['sometimes', 'boolean'],
            'requirements.*.kind' => ['sometimes', Rule::in(array_keys(VisaCatalog::REQUIREMENT_KINDS))],
            'passport_validity_months' => ['nullable', 'integer', 'min:0', 'max:24'],
            'processing_time' => ['nullable', 'string', 'max:150'],
            'validity' => ['nullable', 'string', 'max:150'],
            'entry_type' => ['nullable', Rule::in(array_keys(VisaCatalog::ENTRY_TYPES))],
            'max_stay' => ['nullable', 'string', 'max:150'],
            'service_fee' => $money,
            'government_fee' => $money,
            'currency' => ['sometimes', 'string', 'size:3', 'alpha'],
            'important_notes' => ['nullable', 'string', 'max:5000'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
