<?php

namespace App\Modules\Platform\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Models\AgencyModule;
use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Media\Models\Media;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Support\FeatureCatalog;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Visa\Models\VisaApplicationDocument;

/**
 * What an agency currently uses, counted from live records, and what would
 * stop it moving to another plan.
 */
class SubscriptionUsage
{
    public function __construct(private readonly TenantContext $context) {}

    public function staff(Agency $agency): int
    {
        return AgencyMembership::query()->where('agency_id', $agency->getKey())->where('status', '!=', AgencyMembership::STATUS_DISABLED)->count();
    }

    public function bookingsThisMonth(Agency $agency): int
    {
        $monthStart = now($agency->timezone ?: 'UTC')->startOfMonth()->utc();

        return $this->context->withoutTenancy(fn () => Booking::withTrashed()->where('agency_id', $agency->getKey())->where('created_at', '>=', $monthStart)->count());
    }

    /** Bytes of files the agency stores: website media and visa documents. */
    public function storageBytes(Agency $agency): int
    {
        return $this->context->withoutTenancy(fn () => (int) Media::query()->where('agency_id', $agency->getKey())->sum('size_bytes')
            + (int) VisaApplicationDocument::query()->where('agency_id', $agency->getKey())->sum('size')
            + (int) CustomerDocument::query()->where('agency_id', $agency->getKey())->sum('size'));
    }

    public function customDomains(Agency $agency): int
    {
        return $this->context->withoutTenancy(fn () => AgencyDomain::query()->where('agency_id', $agency->getKey())->where('type', AgencyDomain::TYPE_CUSTOM)->count());
    }

    /** @return list<string> */
    public function enabledServices(Agency $agency): array
    {
        return $this->context->withoutTenancy(fn () => AgencyModule::query()->where('agency_id', $agency->getKey())->where('enabled', true)->pluck('service_key')->all());
    }

    /** @return array<string, int> Feature key => number of things using it. */
    public function featuresInUse(Agency $agency): array
    {
        return $this->context->withoutTenancy(fn () => [
            'online_payments' => PaymentGateway::query()->where('agency_id', $agency->getKey())->where('is_enabled', true)->count(),
            'integrations' => IntegrationConnection::query()->where('agency_id', $agency->getKey())->where('is_enabled', true)->count(),
        ]);
    }

    /**
     * Everything a plan's limits are compared with, counted once. Pass it to summary()
     * and conflicts() when several plans are checked in one request.
     *
     * @return array{staff:int, storage_bytes:int, custom_domains:int, services:list<string>, features:array<string, int>}
     */
    public function measure(Agency $agency): array
    {
        return [
            'staff' => $this->staff($agency),
            'storage_bytes' => $this->storageBytes($agency),
            'custom_domains' => $this->customDomains($agency),
            'services' => $this->enabledServices($agency),
            'features' => $this->featuresInUse($agency),
        ];
    }

    /** @return array<string, mixed> */
    public function summary(Agency $agency, ?SubscriptionPlan $plan, ?array $measured = null): array
    {
        $m = $measured ?? $this->measure($agency);

        return [
            'staff' => ['used' => $m['staff'], 'limit' => $plan?->max_staff],
            'bookings_this_month' => ['used' => $this->bookingsThisMonth($agency), 'limit' => $plan?->max_bookings_per_month],
            'storage_mb' => ['used' => round($m['storage_bytes'] / 1048576, 1), 'limit' => $plan?->storage_mb],
            'custom_domains' => ['used' => $m['custom_domains'], 'allowed' => (bool) $plan?->custom_domain_allowed],
            'features_in_use' => $m['features'],
        ];
    }

    /**
     * Reasons the agency cannot move to $plan as it is today. Limits that only
     * stop new additions (bookings per month) are not conflicts. Without $measured the
     * usage is counted now (as it must be inside a plan change's transaction).
     *
     * @return list<array{code:string, key:?string, message:string}>
     */
    public function conflicts(Agency $agency, SubscriptionPlan $plan, ?array $measured = null): array
    {
        $m = $measured ?? $this->measure($agency);
        $out = [];
        $staff = $m['staff'];
        if ($plan->max_staff !== null && $staff > $plan->max_staff) {
            $out[] = ['code' => 'staff', 'key' => null, 'message' => "{$plan->name} allows {$plan->max_staff} staff accounts; the agency has {$staff}. Disable some staff accounts first."];
        }
        if ($plan->storage_mb !== null) {
            $usedMb = $m['storage_bytes'] / 1048576;
            if ($usedMb > $plan->storage_mb) {
                $out[] = ['code' => 'storage', 'key' => null, 'message' => sprintf('%s allows %d MB of files; the agency stores %.1f MB.', $plan->name, $plan->storage_mb, $usedMb)];
            }
        }
        if (! $plan->custom_domain_allowed && $m['custom_domains'] > 0) {
            $out[] = ['code' => 'custom_domain', 'key' => null, 'message' => "{$plan->name} does not include custom domains. Remove the agency's custom domains first."];
        }
        $names = ServiceCatalog::all();
        foreach ($m['services'] as $key) {
            if (! $plan->allowsService($key)) {
                $out[] = ['code' => 'service', 'key' => $key, 'message' => "{$plan->name} does not include ".($names[$key]['name'] ?? $key).'. Switch the service off first.'];
            }
        }
        foreach ($m['features'] as $feature => $count) {
            if ($count > 0 && ! $plan->hasFeature($feature)) {
                $out[] = ['code' => 'feature', 'key' => $feature, 'message' => "{$plan->name} does not include ".FeatureCatalog::FEATURES[$feature]['name'].'. Disable it first.'];
            }
        }

        return $out;
    }
}
