<?php

namespace App\Modules\Catalogue\Http\Resources;

use App\Modules\Catalogue\Models\TourPackage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TourPackage */
class PackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'service_key' => $this->service_key,
            'travel_type' => $this->travel_type,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'featured_image_url' => $this->featured_image_url,
            'gallery' => $this->gallery ?? [],
            'currency' => $this->currency,
            'price' => $this->price,
            'discounted_price' => $this->discounted_price,
            'effective_price' => $this->effectivePrice(),
            'duration_days' => $this->duration_days,
            'duration_nights' => $this->duration_nights,
            'departure_location' => $this->departure_location,
            'departure_date' => $this->departure_date?->toDateString(),
            'return_date' => $this->return_date?->toDateString(),
            'min_group_size' => $this->min_group_size,
            'max_group_size' => $this->max_group_size,
            'accommodation' => $this->accommodation,
            'inclusions' => $this->inclusions ?? [],
            'exclusions' => $this->exclusions ?? [],
            'important_info' => $this->important_info,
            'cancellation_policy' => $this->cancellation_policy,
            'booking_mode' => $this->booking_mode,
            'availability' => $this->availability,
            'seats_available' => $this->seats_available,
            'is_featured' => $this->is_featured,
            'status' => $this->status,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'destination_id' => $this->destination_id,
            'category_id' => $this->category_id,
            'destination' => $this->whenLoaded('destination', fn () => $this->destination ? [
                'id' => $this->destination->id, 'name' => $this->destination->name, 'slug' => $this->destination->slug,
                'country_code' => $this->destination->country_code, 'city' => $this->destination->city,
            ] : null),
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id, 'name' => $this->category->name, 'slug' => $this->category->slug,
            ] : null),
            'itinerary' => $this->whenLoaded('itinerary', fn () => $this->itinerary->map(fn ($d) => $d->only(['id', 'day_number', 'title', 'description', 'meals', 'accommodation']))->values()),
            'prices' => $this->whenLoaded('prices', fn () => $this->prices->map(fn ($p) => $p->only(['id', 'price_type', 'label', 'amount', 'min_travellers']))->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
