<?php

namespace App\Modules\Hotels\Http\Requests;

use App\Modules\Hotels\Support\HotelCatalog;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HotelRequest extends FormRequest
{
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        $agencyId = app(TenantContext::class)->id();
        $image = ['string', 'max:500', 'regex:#^(https://|/storage/)#'];
        $amenity = Rule::in(array_keys(HotelCatalog::AMENITIES));
        $time = ['nullable', 'date_format:H:i'];

        return [
            'name' => [$req, 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'destination_id' => ['nullable', 'integer', Rule::exists('destinations', 'id')->where('agency_id', $agencyId)->whereNull('deleted_at')],
            'property_type' => ['sometimes', Rule::in(array_keys(HotelCatalog::PROPERTY_TYPES))],
            'star_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => [$req, 'string', 'max:120'],
            'country_code' => [$req, 'string', 'size:2', 'alpha'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'featured_image_url' => ['nullable', ...$image],
            'gallery' => ['nullable', 'array', 'max:20'],
            'gallery.*' => $image,
            'amenities' => ['nullable', 'array', 'max:40'],
            'amenities.*' => [$amenity],
            'check_in_time' => $time,
            'check_out_time' => $time,
            'policies' => ['nullable', 'string', 'max:10000'],
            'cancellation_policy' => ['nullable', 'string', 'max:10000'],
            'currency' => ['sometimes', 'string', 'size:3', 'alpha'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],

            'rooms' => ['sometimes', 'array', 'max:30'],
            'rooms.*.id' => ['nullable', 'integer'],
            'rooms.*.name' => ['required', 'string', 'max:150'],
            'rooms.*.description' => ['nullable', 'string', 'max:5000'],
            'rooms.*.max_adults' => ['required', 'integer', 'min:1', 'max:10'],
            'rooms.*.max_children' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'rooms.*.bed_type' => ['nullable', 'string', 'max:80'],
            'rooms.*.size_sqm' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'rooms.*.board_basis' => ['sometimes', Rule::in(array_keys(HotelCatalog::BOARD_BASIS))],
            'rooms.*.amenities' => ['nullable', 'array', 'max:40'],
            'rooms.*.amenities.*' => [$amenity],
            'rooms.*.images' => ['nullable', 'array', 'max:10'],
            'rooms.*.images.*' => $image,
            'rooms.*.price_per_night' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'rooms.*.availability' => ['sometimes', Rule::in(array_keys(HotelCatalog::AVAILABILITY))],
            'rooms.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}
