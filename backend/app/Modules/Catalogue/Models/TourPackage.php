<?php

namespace App\Modules\Catalogue\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TourPackage extends Model
{
    use BelongsToAgency, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'destination_id', 'category_id', 'service_key', 'title', 'slug', 'travel_type', 'short_description', 'description',
        'featured_image_url', 'gallery', 'currency', 'price', 'discounted_price', 'duration_days', 'duration_nights',
        'departure_location', 'departure_date', 'return_date', 'min_group_size', 'max_group_size', 'accommodation',
        'inclusions', 'exclusions', 'important_info', 'cancellation_policy', 'booking_mode', 'availability',
        'seats_available', 'is_featured', 'status', 'seo_title', 'seo_description',
    ];

    protected function casts(): array
    {
        return [
            'gallery' => 'array',
            'inclusions' => 'array',
            'exclusions' => 'array',
            'price' => 'decimal:2',
            'discounted_price' => 'decimal:2',
            'departure_date' => 'date',
            'return_date' => 'date',
            'is_featured' => 'boolean',
            'duration_days' => 'integer',
            'duration_nights' => 'integer',
            'min_group_size' => 'integer',
            'max_group_size' => 'integer',
            'seats_available' => 'integer',
        ];
    }

    /** @return BelongsTo<Destination, $this> */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    /** @return BelongsTo<PackageCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PackageCategory::class, 'category_id');
    }

    /** @return HasMany<ItineraryDay, $this> */
    public function itinerary(): HasMany
    {
        return $this->hasMany(ItineraryDay::class, 'package_id')->orderBy('sort_order');
    }

    /** @return HasMany<PackagePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PackagePrice::class, 'package_id')->orderBy('sort_order');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), self::STATUS_PUBLISHED);
    }

    /** Price a customer would see first: the discounted price when set. */
    public function effectivePrice(): string
    {
        return (string) ($this->discounted_price ?? $this->price);
    }
}
