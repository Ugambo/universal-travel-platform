<?php

namespace App\Modules\Catalogue\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class PackagePrice extends Model
{
    use BelongsToAgency;

    protected $fillable = ['price_type', 'label', 'amount', 'min_travellers', 'sort_order'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'min_travellers' => 'integer', 'sort_order' => 'integer'];
    }
}
