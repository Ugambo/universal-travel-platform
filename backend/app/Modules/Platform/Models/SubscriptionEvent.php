<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Tenancy\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only history of an agency's subscription. */
class SubscriptionEvent extends Model
{
    use BelongsToAgency;

    public const UPDATED_AT = null;

    protected $fillable = ['agency_id', 'agency_subscription_id', 'event', 'plan_id', 'data', 'actor_type', 'actor_id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
