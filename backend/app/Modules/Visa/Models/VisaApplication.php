<?php

namespace App\Modules\Visa\Models;

use App\Models\User;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Customers\Models\Customer;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisaApplication extends Model
{
    use BelongsToAgency;

    protected $fillable = [
        'first_name', 'last_name', 'gender', 'email', 'phone', 'home_address', 'occupation', 'employer', 'date_of_birth', 'place_of_birth',
        'marital_status', 'nationality', 'passport_number', 'passport_issuing_country', 'passport_issue_date', 'passport_expiry',
        'travel_date', 'return_date', 'purpose', 'accommodation', 'funding_source', 'sponsor_details', 'previous_refusal', 'refusal_details',
        'emergency_contact_name', 'emergency_contact_phone', 'assigned_to', 'internal_notes',
    ];

    protected $hidden = ['passport_number', 'home_address', 'refusal_details', 'internal_notes'];

    protected function casts(): array
    {
        return [
            'service_snapshot' => 'array',
            'passport_number' => 'encrypted',
            'home_address' => 'encrypted',
            'refusal_details' => 'encrypted',
            'previous_refusal' => 'boolean',
            'passport_issue_date' => 'date',
            'date_of_birth' => 'date',
            'passport_expiry' => 'date',
            'travel_date' => 'date',
            'return_date' => 'date',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<VisaService, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(VisaService::class, 'visa_service_id')->withTrashed();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<VisaApplicationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(VisaApplicationDocument::class)->orderBy('id');
    }

    /** @return HasMany<VisaApplicationStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(VisaApplicationStatusHistory::class)->orderBy('id');
    }

    /** @return BelongsTo<Booking, $this> */
    public function feeBooking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'fee_booking_id');
    }

    public function maskedPassport(): ?string
    {
        $number = $this->passport_number;

        return $number ? '••••'.substr($number, -3) : null;
    }
}
