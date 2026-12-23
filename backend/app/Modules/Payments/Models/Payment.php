<?php

namespace App\Modules\Payments\Models;

use App\Models\User;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Support\Money;
use App\Modules\Customers\Models\Customer;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One attempt to collect money for a booking. Status and amounts change only
 * in PaymentService, from server-side gateway verification or a staff record
 * of an offline payment; never from a browser claim.
 */
class Payment extends Model
{
    use BelongsToAgency;

    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** Money was received but did not match what was expected (amount, currency or a reused transaction). */
    public const NEEDS_REVIEW = 'needs_review';

    /** A manual record withdrawn by staff (entered in error). */
    public const VOIDED = 'voided';

    public const OPEN = [self::PENDING, self::PROCESSING];

    public const MANUAL = 'manual';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderByDesc('id');
    }

    public function isManual(): bool
    {
        return $this->gateway === self::MANUAL;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** Amount that can still be refunded, net of completed and in-flight refunds. */
    /** Adds the total of refunds still processing at the gateway, for lists. */
    public function scopeWithRefundsInFlight(Builder $query): void
    {
        $query->withSum(['refunds as refunds_in_flight' => fn ($q) => $q->where('status', Refund::PROCESSING)], 'amount');
    }

    public function refundableMinor(): int
    {
        if ($this->status !== self::SUCCEEDED) {
            return 0;
        }
        // Lists preload the total (withRefundsInFlight) or the refunds; a payment loaded on
        // its own (for example under lock while refunding) asks the database.
        $inFlight = match (true) {
            array_key_exists('refunds_in_flight', $this->attributes) => Money::toMinor($this->attributes['refunds_in_flight']),
            $this->relationLoaded('refunds') => $this->refunds->where('status', Refund::PROCESSING)->sum(fn ($r) => Money::toMinor($r->amount)),
            default => $this->refunds()->where('status', Refund::PROCESSING)->get()->sum(fn ($r) => Money::toMinor($r->amount)),
        };

        return max(0, Money::toMinor($this->amount) - Money::toMinor($this->refunded_amount) - $inFlight);
    }
}
