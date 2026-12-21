<?php

namespace App\Modules\Insurance\Http\Requests;

use App\Modules\Insurance\Support\InsuranceCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InsurancePlanRequest extends FormRequest
{
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'insurer_name' => [$req, 'string', 'max:200'],
            'plan_type' => ['sometimes', Rule::in(array_keys(InsuranceCatalog::PLAN_TYPES))],
            'regions' => ['nullable', 'array', 'max:10'],
            'regions.*' => [Rule::in(array_keys(InsuranceCatalog::REGIONS))],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'benefits' => ['nullable', 'array', 'max:30'],
            'benefits.*.label' => ['required', 'string', 'max:150'],
            'benefits.*.limit' => ['required', 'string', 'max:100'],
            'excess' => ['nullable', 'string', 'max:200'],
            'exclusions' => ['nullable', 'string', 'max:10000'],
            'max_trip_days' => ['nullable', 'integer', 'min:1', 'max:'.InsuranceCatalog::MAX_DAYS],
            'min_age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'max_age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'price_basis' => ['sometimes', Rule::in(array_keys(InsuranceCatalog::PRICE_BASIS))],
            'currency' => ['sometimes', 'string', 'size:3', 'alpha'],
            'policy_wording_url' => ['nullable', 'string', 'max:500', 'regex:#^(https://|/storage/)#'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return ['policy_wording_url.regex' => 'Use an https:// link to the insurer\'s policy wording.'];
    }
}
