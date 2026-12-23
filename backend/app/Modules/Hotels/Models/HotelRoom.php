<?php

namespace App\Modules\Hotels\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A room category of a hotel, with an indicative nightly rate set by the agency. */
class HotelRoom extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'name', 'description', 'max_adults', 'max_children', 'bed_type', 'size_sqm', 'board_basis', 'amenities', 'images',
        'price_per_night', 'availability', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'amenities' => 'array',
            'images' => 'array',
            'price_per_night' => 'decimal:2',
            'max_adults' => 'integer',
            'max_children' => 'integer',
            'size_sqm' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Hotel, $this> */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function bookable(): bool
    {
        return $this->is_active && $this->availability !== 'sold_out';
    }

    /** Whether $rooms of this category can sleep the party (infants share a bed and are not counted). */
    public function fits(int $rooms, int $adults, int $children): bool
    {
        return $adults <= $rooms * $this->max_adults
            && $adults + $children <= $rooms * ($this->max_adults + $this->max_children)
            && $adults >= $rooms;
    }
}
