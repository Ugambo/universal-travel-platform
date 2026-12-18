<?php

namespace App\Modules\Catalogue\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class ItineraryDay extends Model
{
    use BelongsToAgency;

    protected $table = 'package_itinerary_days';

    protected $fillable = ['day_number', 'title', 'description', 'meals', 'accommodation', 'sort_order'];

    protected function casts(): array
    {
        return ['day_number' => 'integer', 'sort_order' => 'integer'];
    }
}
