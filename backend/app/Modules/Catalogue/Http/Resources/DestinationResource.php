<?php

namespace App\Modules\Catalogue\Http\Resources;

use App\Modules\Catalogue\Models\Destination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Destination */
class DestinationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'country_code' => $this->country_code,
            'city' => $this->city,
            'scope' => $this->scope,
            'summary' => $this->summary,
            'description' => $this->description,
            'featured_image_url' => $this->featured_image_url,
            'gallery' => $this->gallery ?? [],
            'attractions' => $this->attractions ?? [],
            'best_season' => $this->best_season,
            'travel_info' => $this->travel_info,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'is_featured' => $this->is_featured,
            'status' => $this->status,
            'sort_order' => $this->sort_order,
            'packages_count' => $this->whenCounted('packages'),
            'packages' => PackageResource::collection($this->whenLoaded('packages')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
