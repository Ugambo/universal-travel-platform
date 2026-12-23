<?php

namespace App\Modules\Catalogue\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PackageCategory extends Model
{
    use BelongsToAgency;

    protected $fillable = ['name', 'slug', 'description', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /** @return HasMany<TourPackage, $this> */
    public function packages(): HasMany
    {
        return $this->hasMany(TourPackage::class, 'category_id');
    }
}
