<?php

namespace App\Modules\Insurance\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InsurancePlan extends Model
{
    use BelongsToAgency, SoftDeletes;

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'name', 'slug', 'insurer_name', 'plan_type', 'regions', 'summary', 'description', 'benefits', 'excess', 'exclusions',
        'max_trip_days', 'min_age', 'max_age', 'price', 'price_basis', 'currency', 'policy_wording_url', 'is_featured', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'regions' => 'array',
            'benefits' => 'array',
            'max_trip_days' => 'integer',
            'min_age' => 'integer',
            'max_age' => 'integer',
            'price' => 'decimal:2',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), self::STATUS_PUBLISHED);
    }
}
