<?php

namespace App\Modules\Bookings\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class QuotationItem extends Model
{
    use BelongsToAgency;

    protected $fillable = ['description', 'quantity', 'unit_price', 'amount', 'sort_order'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2'];
    }
}
