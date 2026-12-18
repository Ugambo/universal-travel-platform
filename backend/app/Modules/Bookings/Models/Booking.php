<?php

namespace App\Modules\Bookings\Models;

use App\Models\User;
use App\Modules\Bookings\Support\Money;
use App\Modules\Catalogue\Models\TourPackage;
use App\Modules\Customers\Models\Customer;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use BelongsToAgency, SoftDeletes;

    /** Status, amounts and payment fields are never mass assigned: they change through BookingService only. */
    protected $fillable = [
        'customer_id', 'package_id', 'service_key', 'package_title', 'destination_text', 'travel_date', 'return_date',
        'adults', 'children', 'infants', 'special_requests', 'source', 'assigned_to',
        'contact_name', 'contact_email', 'contact_phone', 'internal_notes',
    ];

    protected function casts(): array
    {
        return [
            'travel_date' => 'date',
            'return_date' => 'date',
            'adults' => 'integer',
            'children' => 'integer',
            'infants' => 'integer',
            'subtotal' => 'decimal:2',
            'taxes' => 'decimal:2',
            'fees' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(TourPackage::class, 'package_id')->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function travellers(): HasMany
    {
        return $this->hasMany(BookingTraveller::class)->orderBy('sort_order');
    }

    public function history(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('id');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->orderByDesc('version');
    }

    public function travellerCount(): int
    {
        return $this->adults + $this->children + $this->infants;
    }

    public function outstanding(): string
    {
        return Money::format(max(0, Money::toMinor($this->total) - Money::toMinor($this->amount_paid)));
    }
}
