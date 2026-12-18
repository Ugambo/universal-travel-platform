<?php

namespace App\Modules\Catalogue\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DestinationRequest extends FormRequest
{
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        $image = ['string', 'max:500', 'regex:#^(https://|/storage/)#'];

        return [
            'name' => [$req, 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'country_code' => [$req, 'string', 'size:2', 'alpha'],
            'city' => ['nullable', 'string', 'max:120'],
            'scope' => ['sometimes', 'in:domestic,international'],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'featured_image_url' => ['nullable', ...$image],
            'gallery' => ['nullable', 'array', 'max:20'],
            'gallery.*' => $image,
            'attractions' => ['nullable', 'array', 'max:30'],
            'attractions.*' => ['string', 'max:150'],
            'best_season' => ['nullable', 'string', 'max:150'],
            'travel_info' => ['nullable', 'string', 'max:10000'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:draft,published'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
