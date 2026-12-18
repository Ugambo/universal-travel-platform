<?php

namespace App\Modules\Agencies\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyModule;
use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;

/** Enables/disables travel services for an agency, within its plan. */
class AgencyServiceManager
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogger $audit,
    ) {}

    /** @return list<array<string, mixed>> */
    public function list(Agency $agency, bool $enabledOnly = false): array
    {
        $stored = $this->context->runAs($agency, fn () => AgencyModule::query()->get()->keyBy('service_key'));
        $plan = $this->subscriptions->activePlan($agency);

        $out = [];
        foreach (ServiceCatalog::all() as $key => $def) {
            $module = $stored->get($key);
            $enabled = (bool) $module?->enabled && ($plan?->allowsService($key) ?? false);
            if ($enabledOnly && ! $enabled) {
                continue;
            }
            $out[] = [
                'key' => $key,
                'name' => $module?->display_name ?: $def['name'],
                'default_name' => $def['name'],
                'description' => $def['description'],
                'enabled' => $enabled,
                'booking_mode' => $module?->booking_mode ?? AgencyModule::MODE_ENQUIRY,
                'instant_capable' => $def['instant_capable'],
                'allowed_by_plan' => $plan?->allowsService($key) ?? false,
            ];
        }

        return $out;
    }

    /** Enabled by the agency AND allowed by its current plan. */
    public function isEnabled(Agency $agency, string $serviceKey): bool
    {
        foreach ($this->list($agency, true) as $service) {
            if ($service['key'] === $serviceKey) {
                return true;
            }
        }

        return false;
    }

    /** @param array{enabled?: bool, booking_mode?: string, display_name?: ?string} $data */
    public function update(Agency $agency, string $serviceKey, array $data): AgencyModule
    {
        if (! ServiceCatalog::exists($serviceKey)) {
            throw ApiException::notFound('Unknown service.');
        }
        if (($data['enabled'] ?? false) === true) {
            $this->subscriptions->assertServiceAllowed($agency, $serviceKey);
        }
        if (($data['booking_mode'] ?? null) === AgencyModule::MODE_INSTANT) {
            if (! ServiceCatalog::all()[$serviceKey]['instant_capable']) {
                throw new ApiException('This service only supports enquiry-based booking.', 'instant_not_supported');
            }
            // Instant booking needs a connected inventory provider + payment gateway (Phases 8–9).
            // Until one exists, never let the website advertise bookings that cannot be fulfilled.
            throw new ApiException('Instant booking becomes available once an inventory provider and a payment gateway are connected for this service.', 'instant_requires_integration');
        }

        return $this->context->runAs($agency, function () use ($serviceKey, $data) {
            $module = AgencyModule::query()->firstOrNew(['service_key' => $serviceKey]);
            $module->fill(array_intersect_key($data, array_flip(['enabled', 'booking_mode', 'display_name'])));
            $module->booking_mode ??= AgencyModule::MODE_ENQUIRY;
            $isNew = ! $module->exists;
            $module->save();
            $isNew
                ? $this->audit->log('agency.service.created', $module, [], $module->only(['service_key', 'enabled', 'booking_mode']))
                : $this->audit->logChanges('agency.service.updated', $module);

            return $module;
        });
    }

    /** @param list<string> $keys */
    public function enableMany(Agency $agency, array $keys): void
    {
        foreach ($keys as $key) {
            $this->update($agency, $key, ['enabled' => true]);
        }
    }
}
