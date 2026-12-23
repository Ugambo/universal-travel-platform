<?php

namespace App\Modules\Hotels\Http\Resources;

use App\Modules\Hotels\Models\Hotel;
use App\Modules\Hotels\Models\HotelRoom;
use App\Modules\Hotels\Support\HotelCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Hotel
 *
 * @property-read string|null $price_from present only on search results (cheapest matching room)
 * @property-read int|null $matching_rooms present only on search results
 */
class HotelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $staff = $request->is('api/v1/agency/*');
        $rooms = $this->relationLoaded('rooms') ? $this->rooms->filter(fn (HotelRoom $r) => $staff || $r->is_active)->values() : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'property_type' => $this->property_type,
            'property_type_label' => HotelCatalog::PROPERTY_TYPES[$this->property_type] ?? $this->property_type,
            'star_rating' => $this->star_rating,
            'address' => $this->address,
            'city' => $this->city,
            'country_code' => $this->country_code,
            'destination' => $this->whenLoaded('destination', fn () => $this->destination ? $this->destination->only(['id', 'name', 'slug']) : null),
            'short_description' => $this->short_description,
            'description' => $this->description,
            'featured_image_url' => $this->featured_image_url,
            'gallery' => $this->gallery ?? [],
            'amenities' => $this->amenities ?? [],
            'check_in_time' => $this->check_in_time,
            'check_out_time' => $this->check_out_time,
            'policies' => $this->policies,
            'cancellation_policy' => $this->cancellation_policy,
            'currency' => $this->currency,
            'price_from' => $this->when(array_key_exists('price_from', $this->getAttributes()), fn () => $this->price_from === null ? null : number_format((float) $this->price_from, 2, '.', '')),
            'matching_rooms' => $this->when(array_key_exists('matching_rooms', $this->getAttributes()), fn () => (int) $this->matching_rooms),
            'is_featured' => $this->is_featured,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'rooms' => $rooms?->map(fn (HotelRoom $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'description' => $r->description,
                'max_adults' => $r->max_adults,
                'max_children' => $r->max_children,
                'bed_type' => $r->bed_type,
                'size_sqm' => $r->size_sqm,
                'board_basis' => $r->board_basis,
                'board_basis_label' => HotelCatalog::BOARD_BASIS[$r->board_basis] ?? $r->board_basis,
                'amenities' => $r->amenities ?? [],
                'images' => $r->images ?? [],
                'price_per_night' => $r->price_per_night,
                'availability' => $r->availability,
                'availability_label' => HotelCatalog::AVAILABILITY[$r->availability] ?? $r->availability,
                'is_active' => $r->is_active,
            ])->all(),
            'rooms_count' => $this->when($staff && isset($this->rooms_count), fn () => (int) $this->rooms_count),
            'status' => $this->when($staff, $this->status),
            'sort_order' => $this->when($staff, $this->sort_order),
            'created_at' => $this->when($staff, fn () => $this->created_at?->toIso8601String()),
            'updated_at' => $this->when($staff, fn () => $this->updated_at?->toIso8601String()),
        ];
    }
}
