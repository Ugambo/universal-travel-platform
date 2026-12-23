<?php

namespace App\Modules\Tenancy\Concerns;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Tenancy\Exceptions\CrossTenantWriteAttempt;
use App\Modules\Tenancy\Exceptions\TenantContextMissing;
use App\Modules\Tenancy\Scopes\AgencyScope;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as agency-owned.
 *
 *  - Reads are filtered to the current agency (fail-closed global scope).
 *  - On create, agency_id is filled from the context; writing a different
 *    agency's id is rejected.
 *  - agency_id is immutable after creation.
 *
 * Cross-tenant access requires TenantContext::withoutTenancy().
 *
 * @mixin Model
 */
trait BelongsToAgency
{
    public static function bootBelongsToAgency(): void
    {
        static::addGlobalScope(new AgencyScope);

        static::creating(function (Model $model) {
            $context = app(TenantContext::class);
            $current = $context->id();

            if ($model->getAttribute('agency_id') === null) {
                if ($current === null) {
                    throw new TenantContextMissing(sprintf('Cannot create %s without an agency context.', class_basename($model)));
                }
                $model->setAttribute('agency_id', $current);

                return;
            }

            if (! $context->isBypassed() && (int) $model->getAttribute('agency_id') !== $current) {
                throw new CrossTenantWriteAttempt(sprintf('Refusing to create %s for another agency.', class_basename($model)));
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('agency_id')) {
                throw new CrossTenantWriteAttempt(sprintf('The agency of %s cannot be changed.', class_basename($model)));
            }
        });
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
