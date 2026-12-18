<?php

namespace App\Modules\Catalogue\Http\Requests;

use App\Modules\Catalogue\Support\TravelTypes;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PackageRequest extends FormRequest
{
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        $agencyId = app(TenantContext::class)->id();
        $image = ['string', 'max:500', 'regex:#^(https://|/storage/)#'];
        $money = ['numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];

        return [
            'title' => [$req, 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            // Only this agency's (non-deleted) destinations and categories can be linked.
            'destination_id' => ['nullable', 'integer', Rule::exists('destinations', 'id')->where('agency_id', $agencyId)->whereNull('deleted_at')],
            'category_id' => ['nullable', 'integer', Rule::exists('package_categories', 'id')->where('agency_id', $agencyId)],
            'service_key' => ['sometimes', Rule::in(TravelTypes::PACKAGE_SERVICES)],
            'travel_type' => ['nullable', Rule::in(array_keys(TravelTypes::TRAVEL_TYPES))],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:50000'],
            'featured_image_url' => ['nullable', ...$image],
            'gallery' => ['nullable', 'array', 'max:20'],
            'gallery.*' => $image,
            'currency' => ['sometimes', 'string', 'size:3', 'alpha'],
            'price' => [$req, ...$money],
            'discounted_price' => ['nullable', ...$money, 'lt:price'],
            'duration_days' => [$req, 'integer', 'min:1', 'max:365'],
            'duration_nights' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'departure_location' => ['nullable', 'string', 'max:150'],
            'departure_date' => ['nullable', 'date'],
            'return_date' => ['nullable', 'date', 'after_or_equal:departure_date'],
            'min_group_size' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_group_size' => ['nullable', 'integer', 'min:1', 'max:10000', 'gte:min_group_size'],
            'accommodation' => ['nullable', 'string', 'max:5000'],
            'inclusions' => ['nullable', 'array', 'max:50'],
            'inclusions.*' => ['string', 'max:255'],
            'exclusions' => ['nullable', 'array', 'max:50'],
            'exclusions.*' => ['string', 'max:255'],
            'important_info' => ['nullable', 'string', 'max:10000'],
            'cancellation_policy' => ['nullable', 'string', 'max:10000'],
            'booking_mode' => ['sometimes', 'in:enquiry,instant'],
            'availability' => ['sometimes', 'in:available,limited,sold_out,on_request'],
            'seats_available' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],

            'itinerary' => ['sometimes', 'array', 'max:60'],
            'itinerary.*.day_number' => ['required', 'integer', 'min:1', 'max:365'],
            'itinerary.*.title' => ['required', 'string', 'max:200'],
            'itinerary.*.description' => ['nullable', 'string', 'max:5000'],
            'itinerary.*.meals' => ['nullable', 'string', 'max:100'],
            'itinerary.*.accommodation' => ['nullable', 'string', 'max:200'],

            'prices' => ['sometimes', 'array', 'max:20'],
            'prices.*.price_type' => ['required', Rule::in(array_keys(TravelTypes::PRICE_TYPES))],
            'prices.*.label' => ['required', 'string', 'max:120'],
            'prices.*.amount' => ['required', ...$money],
            'prices.*.min_travellers' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return ['discounted_price.lt' => 'The discounted price must be lower than the regular price.'];
    }
}
