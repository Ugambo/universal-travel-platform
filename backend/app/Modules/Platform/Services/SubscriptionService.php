<?php

namespace App\Modules\Platform\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Platform\Models\AgencySubscription;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Carbon;

/**
 * Subscription lifecycle and SERVER-SIDE plan limit enforcement.
 * Every limited operation must call an assert* method before writing.
 */
class SubscriptionService
{
    public function __construct(private readonly TenantContext $context) {}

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

    public function subscribe(Agency $agency, SubscriptionPlan $plan, string $cycle = 'monthly', ?Carbon $startsAt = null): AgencySubscription
    {
        $startsAt ??= now();
        [$status, $endsAt, $price] = match ($cycle) {
            'trial' => [AgencySubscription::STATUS_TRIALING, $startsAt->copy()->addDays(max(1, $plan->trial_days)), 0],
            'annual' => [AgencySubscription::STATUS_ACTIVE, $startsAt->copy()->addYear(), $plan->price_annual],
            'monthly' => [AgencySubscription::STATUS_ACTIVE, $startsAt->copy()->addMonth(), $plan->price_monthly],
            'custom' => [AgencySubscription::STATUS_ACTIVE, null, $plan->price_monthly],
            default => throw new ApiException('Unknown billing cycle.', 'invalid_billing_cycle'),
        };

        return $this->context->withoutTenancy(function () use ($agency, $plan, $cycle, $startsAt, $status, $endsAt, $price) {
            AgencySubscription::query()
                ->where('agency_id', $agency->getKey())
                ->whereIn('status', AgencySubscription::USABLE)
                ->update(['status' => AgencySubscription::STATUS_CANCELLED, 'cancelled_at' => now(), 'auto_renew' => false]);

            return AgencySubscription::query()->create([
                'agency_id' => $agency->getKey(),
                'subscription_plan_id' => $plan->getKey(),
                'status' => $status,
                'billing_cycle' => $cycle,
                'price' => $price,
                'currency' => $plan->currency,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);
        });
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
        $count = AgencyMembership::query()->where('agency_id', $agency->getKey())->where('status', '!=', AgencyMembership::STATUS_DISABLED)->count();
        if ($count >= $plan->max_staff) {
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
        $monthStart = now($agency->timezone ?: 'UTC')->startOfMonth()->utc();
        $count = $this->context->withoutTenancy(fn () => Booking::withTrashed()
            ->where('agency_id', $agency->getKey())->where('created_at', '>=', $monthStart)->count());
        if ($count >= $plan->max_bookings_per_month) {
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

    /** @return array<string, mixed> */
    public function summary(Agency $agency): array
    {
        $sub = $this->current($agency);
        $plan = $sub?->plan;

        return [
            'status' => $sub?->isUsable() ? $sub->status : 'inactive',
            'billing_cycle' => $sub?->billing_cycle,
            'starts_at' => $sub?->starts_at?->toIso8601String(),
            'ends_at' => $sub?->ends_at?->toIso8601String(),
            'plan' => $plan ? [
                'key' => $plan->key,
                'name' => $plan->name,
                'max_staff' => $plan->max_staff,
                'max_bookings_per_month' => $plan->max_bookings_per_month,
                'storage_mb' => $plan->storage_mb,
                'custom_domain_allowed' => $plan->custom_domain_allowed,
                'services' => $plan->services,
            ] : null,
        ];
    }
}
