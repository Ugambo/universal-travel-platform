<?php

namespace App\Modules\Visa\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class VisaService extends Model
{
    use BelongsToAgency, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'country_code', 'visa_category', 'name', 'slug', 'short_description', 'description', 'requirements', 'processing_time',
        'validity', 'entry_type', 'max_stay', 'passport_validity_months', 'service_fee', 'government_fee', 'currency', 'important_notes', 'is_featured',
        'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'requirements' => 'array',
            'service_fee' => 'decimal:2',
            'government_fee' => 'decimal:2',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
            'passport_validity_months' => 'integer',
        ];
    }

    /** @return HasMany<VisaApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(VisaApplication::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), self::STATUS_PUBLISHED);
    }

    /** The service as the customer saw it when applying. */
    public function snapshot(): array
    {
        return [
            'name' => $this->name,
            'slug' => $this->slug,
            'country_code' => $this->country_code,
            'visa_category' => $this->visa_category,
            'processing_time' => $this->processing_time,
            'validity' => $this->validity,
            'entry_type' => $this->entry_type,
            'service_fee' => $this->service_fee,
            'government_fee' => $this->government_fee,
            'currency' => $this->currency,
            'passport_validity_months' => $this->passport_validity_months,
            'requirements' => array_values($this->requirements ?? []),
        ];
    }
}
