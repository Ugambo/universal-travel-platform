<?php

namespace App\Modules\Catalogue\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Destination extends Model
{
    use BelongsToAgency, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'name', 'slug', 'country_code', 'city', 'scope', 'summary', 'description', 'featured_image_url', 'gallery',
        'attractions', 'best_season', 'travel_info', 'seo_title', 'seo_description', 'is_featured', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['gallery' => 'array', 'attractions' => 'array', 'is_featured' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @return HasMany<TourPackage, $this> */
    public function packages(): HasMany
    {
        return $this->hasMany(TourPackage::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), self::STATUS_PUBLISHED);
    }
}
