<?php

namespace App\Modules\Platform\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Platform\Models\AgencySubscription;
use App\Modules\Platform\Models\SubscriptionEvent;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Support\FeatureCatalog;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Carbon;

/**
 * Subscription lifecycle and SERVER-SIDE plan limit enforcement.
 * Every limited operation must call an assert* method before writing.
 */
class SubscriptionService
{
    public function __construct(private readonly TenantContext $context, private readonly SubscriptionUsage $usage) {}

    public function current(Agency $agency): ?AgencySubscription
    {
        return $this->context->withoutTenancy(fn () => AgencySubscription::query()
            ->where('agency_id', $agency->getKey())
            ->whereIn('status', AgencySubscription::USABLE)
            ->with('plan')
            ->latest('starts_at')
            ->latest('id')
            ->first());
    }

    public function activePlan(Agency $agency): ?SubscriptionPlan
    {
        $subscription = $this->current($agency);

        return $subscription?->isUsable() ? $subscription->plan : null;
    }

    /**
     * Starts a new subscription period on $plan, ending any usable one. No money
     * moves: price records what was agreed; the operator collects it offline.
     *
     * @param  array{type?: string, id?: ?int}  $actor
     */
    public function subscribe(Agency $agency, SubscriptionPlan $plan, string $cycle = 'monthly', ?Carbon $startsAt = null, array $actor = []): AgencySubscription
    {
        $startsAt ??= now();
        [$status, $endsAt, $price] = match ($cycle) {
            'trial' => [AgencySubscription::STATUS_TRIALING, $startsAt->copy()->addDays(max(1, $plan->trial_days)), 0],
            'annual' => [AgencySubscription::STATUS_ACTIVE, $startsAt->copy()->addYear(), $plan->price_annual],
            'monthly' => [AgencySubscription::STATUS_ACTIVE, $startsAt->copy()->addMonth(), $plan->price_monthly],
            'custom' => [AgencySubscription::STATUS_ACTIVE, null, $plan->price_monthly],
            default => throw new ApiException('Unknown billing cycle.', 'invalid_billing_cycle'),
        };

        return $this->context->withoutTenancy(function () use ($agency, $plan, $cycle, $startsAt, $status, $endsAt, $price, $actor) {
            $previous = AgencySubscription::query()->where('agency_id', $agency->getKey())->whereIn('status', AgencySubscription::USABLE)->with('plan')->latest('id')->first();
            AgencySubscription::query()
                ->where('agency_id', $agency->getKey())
                ->whereIn('status', AgencySubscription::USABLE)
                ->update(['status' => AgencySubscription::STATUS_CANCELLED, 'cancelled_at' => now(), 'auto_renew' => false]);

            $subscription = AgencySubscription::query()->create([
                'agency_id' => $agency->getKey(),
                'subscription_plan_id' => $plan->getKey(),
                'status' => $status,
                'billing_cycle' => $cycle,
                'price' => $price,
                'currency' => $plan->currency,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);
            $this->record($agency, $subscription, $previous ? 'plan_changed' : 'started', $plan, [
                'billing_cycle' => $cycle, 'price' => (string) $price, 'currency' => $plan->currency,
                'ends_at' => $endsAt?->toIso8601String(), 'previous_plan' => $previous?->plan?->name,
            ], $actor);

            return $subscription;
        });
    }

    /** @param  array{type?: string, id?: ?int}  $actor */
    public function record(Agency $agency, ?AgencySubscription $subscription, string $event, ?SubscriptionPlan $plan, array $data = [], array $actor = []): SubscriptionEvent
    {
        return $this->context->withoutTenancy(fn () => SubscriptionEvent::query()->create([
            'agency_id' => $agency->getKey(),
            'agency_subscription_id' => $subscription?->getKey(),
            'event' => $event,
            'plan_id' => $plan?->getKey(),
            'data' => array_filter($data, fn ($v) => $v !== null),
            'actor_type' => $actor['type'] ?? 'system',
            'actor_id' => $actor['id'] ?? null,
        ]));
    }

    public function startTrial(Agency $agency): AgencySubscription
    {
        $plan = SubscriptionPlan::query()->where('key', 'free_trial')->where('is_active', true)->first()
            ?? throw new ApiException('The Free Trial plan is not configured.', 'plan_missing', 500);

        return $this->subscribe($agency, $plan, 'trial');
    }

    private function requirePlan(Agency $agency): SubscriptionPlan
    {
        return $this->activePlan($agency)
            ?? throw ApiException::forbidden('The agency has no active subscription.', 'subscription_inactive');
    }

    public function assertCanAddStaff(Agency $agency): void
    {
        $plan = $this->requirePlan($agency);
        if ($plan->max_staff === null) {
            return;
        }
        if ($this->usage->staff($agency) >= $plan->max_staff) {
            throw ApiException::forbidden("Your {$plan->name} plan allows up to {$plan->max_staff} staff accounts.", 'plan_limit_staff');
        }
    }

    public function assertServiceAllowed(Agency $agency, string $serviceKey): void
    {
        $plan = $this->requirePlan($agency);
        if (! $plan->allowsService($serviceKey)) {
            throw ApiException::forbidden("The {$plan->name} plan does not include this service.", 'plan_limit_service');
        }
    }

    /** Bookings created this calendar month (agency time zone) against the plan's monthly allowance. */
    public function assertCanCreateBooking(Agency $agency): void
    {
        $plan = $this->requirePlan($agency);
        if ($plan->max_bookings_per_month === null) {
            return;
        }
        if ($this->usage->bookingsThisMonth($agency) >= $plan->max_bookings_per_month) {
            throw ApiException::forbidden("This agency has reached its {$plan->name} plan limit of {$plan->max_bookings_per_month} bookings this month.", 'plan_limit_bookings');
        }
    }

    public function assertCustomDomainAllowed(Agency $agency): void
    {
        $plan = $this->requirePlan($agency);
        if (! $plan->custom_domain_allowed) {
            throw ApiException::forbidden("Custom domains are not available on the {$plan->name} plan.", 'plan_limit_custom_domain');
        }
    }

    /** Whether the agency's active plan includes a feature (no active plan: no). */
    public function featureEnabled(Agency $agency, string $feature): bool
    {
        return (bool) $this->activePlan($agency)?->hasFeature($feature);
    }

    public function assertFeature(Agency $agency, string $feature): void
    {
        $plan = $this->requirePlan($agency);
        if (! $plan->hasFeature($feature)) {
            $name = FeatureCatalog::FEATURES[$feature]['name'] ?? $feature;
            throw ApiException::forbidden("{$name} is not included in the {$plan->name} plan.", 'plan_limit_feature', ['feature' => $feature]);
        }
    }

    /** Refuses a new file that would take the agency over its plan's storage. */
    public function assertStorageAvailable(Agency $agency, int $bytes): void
    {
        $plan = $this->requirePlan($agency);
        if ($plan->storage_mb === null) {
            return;
        }
        $used = $this->usage->storageBytes($agency);
        if ($used + $bytes > $plan->storage_mb * 1048576) {
            throw ApiException::forbidden(sprintf('This file would exceed the %s plan storage of %d MB (%.1f MB used).', $plan->name, $plan->storage_mb, $used / 1048576), 'plan_limit_storage');
        }
    }

    /** @return array<string, mixed> */
    public function summary(Agency $agency): array
    {
        $sub = $this->current($agency);
        $plan = $sub?->plan;

        return [
            'status' => $sub?->isUsable() ? $sub->status : 'inactive',
            'billing_cycle' => $sub?->billing_cycle,
            'price' => $sub?->price,
            'currency' => $sub?->currency,
            'starts_at' => $sub?->starts_at?->toIso8601String(),
            'ends_at' => $sub?->ends_at?->toIso8601String(),
            'grace_ends_at' => $sub?->status === AgencySubscription::STATUS_PAST_DUE ? $sub->grace_ends_at?->toIso8601String() : null,
            'cancel_requested_at' => $sub?->cancel_requested_at?->toIso8601String(),
            'plan' => $plan ? [
                'key' => $plan->key,
                'name' => $plan->name,
                'max_staff' => $plan->max_staff,
                'max_bookings_per_month' => $plan->max_bookings_per_month,
                'storage_mb' => $plan->storage_mb,
                'custom_domain_allowed' => $plan->custom_domain_allowed,
                'services' => $plan->services,
                'features' => FeatureCatalog::normalize($plan->features),
            ] : null,
        ];
    }
}
