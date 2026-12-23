<?php

namespace App\Modules\Customers\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Traveller extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'customer_id', 'title', 'first_name', 'last_name', 'relationship', 'date_of_birth', 'gender',
        'nationality', 'passport_number', 'passport_expiry',
    ];

    protected $hidden = ['passport_number'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'passport_expiry' => 'date',
            'passport_number' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
