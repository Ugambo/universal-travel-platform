<?php

namespace App\Modules\Platform\Models;

use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgencySubscription extends Model
{
    use BelongsToAgency;

    public const STATUS_TRIALING = 'trialing';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAST_DUE = 'past_due';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    /** Statuses in which the agency may use its plan. */
    public const USABLE = [self::STATUS_TRIALING, self::STATUS_ACTIVE, self::STATUS_PAST_DUE];

    protected $fillable = [
        'agency_id', 'subscription_plan_id', 'status', 'billing_cycle', 'price', 'currency',
        'starts_at', 'ends_at', 'grace_ends_at', 'cancelled_at', 'cancel_requested_at', 'auto_renew', 'renewal_reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancel_requested_at' => 'datetime',
            'renewal_reminded_at' => 'datetime',
            'auto_renew' => 'boolean',
        ];
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    /** Usable while in its period, or during the grace period after it ended unpaid. */
    public function isUsable(): bool
    {
        if (! in_array($this->status, self::USABLE, true)) {
            return false;
        }
        if ($this->status === self::STATUS_PAST_DUE) {
            return $this->grace_ends_at !== null && $this->grace_ends_at->isFuture();
        }

        return $this->ends_at === null || $this->ends_at->isFuture();
    }
}
