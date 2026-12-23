<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A plan change or renewal asked for by an agency, or scheduled for the end of its period. */
class SubscriptionChange extends Model
{
    use BelongsToAgency;

    public const PENDING = 'pending';

    public const SCHEDULED = 'scheduled';

    public const APPLIED = 'applied';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const OPEN = [self::PENDING, self::SCHEDULED];

    protected $fillable = [
        'agency_id', 'agency_subscription_id', 'from_plan_id', 'to_plan_id', 'kind', 'billing_cycle', 'status',
        'effective_at', 'note', 'decision_note', 'requested_by', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return ['effective_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function fromPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'from_plan_id');
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function toPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'to_plan_id');
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
