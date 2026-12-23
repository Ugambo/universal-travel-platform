<?php

namespace App\Modules\Bookings\Models;

use App\Models\User;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Bookings\Support\Money;
use App\Modules\Catalogue\Models\TourPackage;
use App\Modules\Customers\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;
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
        'contact_name', 'contact_email', 'contact_phone', 'internal_notes', 'service_details',
    ];

    protected function casts(): array
    {
        return [
            'travel_date' => 'date',
            'service_details' => 'array',
            'supplier_references' => 'array',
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
            'amount_refunded' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'invoice_issued_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** A confirmation document exists once the agency has confirmed the booking. */
    public function hasConfirmation(): bool
    {
        return in_array($this->status, [BookingStatus::CONFIRMED, BookingStatus::COMPLETED], true);
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<TourPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(TourPackage::class, 'package_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<BookingTraveller, $this> */
    public function travellers(): HasMany
    {
        return $this->hasMany(BookingTraveller::class)->orderBy('sort_order');
    }

    /** @return HasMany<BookingStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('id');
    }

    /** @return HasMany<Quotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->orderByDesc('version');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('id');
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderByDesc('id');
    }

    /** Money received and kept: verified payments minus completed refunds. */
    public function netPaidMinor(): int
    {
        return Money::toMinor($this->amount_paid) - Money::toMinor($this->amount_refunded);
    }

    /**
     * What the customer still owes against the price. Based on money received
     * (not net of refunds): a refund is the agency's decision and never turns
     * into a new demand for payment.
     */
    public function outstandingMinor(): int
    {
        return max(0, Money::toMinor($this->total) - Money::toMinor($this->amount_paid));
    }

    public function depositMet(): bool
    {
        $deposit = Money::toMinor($this->deposit_amount ?? '0');

        return $deposit > 0 && Money::toMinor($this->amount_paid) >= $deposit;
    }

    /** @return list<string> manual transitions currently possible (deposit rule applied) */
    public function manualTargets(): array
    {
        return array_values(array_filter(
            BookingStatus::manualTargets($this->status),
            fn ($to) => ! BookingStatus::needsDeposit($this->status, $to) || $this->depositMet(),
        ));
    }

    public function travellerCount(): int
    {
        return $this->adults + $this->children + $this->infants;
    }

    public function outstanding(): string
    {
        return Money::format($this->outstandingMinor());
    }
}
