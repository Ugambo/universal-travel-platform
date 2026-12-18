<?php

namespace App\Modules\Bookings\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;

class BookingTraveller extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'traveller_type', 'title', 'first_name', 'last_name', 'date_of_birth', 'gender', 'nationality',
        'passport_number', 'passport_expiry', 'is_lead', 'sort_order',
    ];

    protected $hidden = ['passport_number'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'passport_expiry' => 'date',
            'passport_number' => 'encrypted',
            'is_lead' => 'boolean',
        ];
    }

    public function maskedPassport(): ?string
    {
        $n = $this->passport_number;

        return $n ? str_repeat('•', max(0, strlen($n) - 3)).substr($n, -3) : null;
    }
}
