<?php

namespace App\Modules\Tenancy;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use Illuminate\Support\Facades\Cache;

/**
 * Maps a request host to an agency. Only VERIFIED domains resolve, so an
 * arbitrary Host / X-Tenant-Domain value can never select an agency that does
 * not own that domain.
 */
class TenantResolver
{
    public function __construct(private readonly TenantContext $context) {}

    public static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host; // strip port
        $host = rtrim($host, '.');

        return $host;
    }

    public function isStandalone(): bool
    {
        return config('tenancy.mode') === 'single';
    }

    public function isCentralHost(string $host): bool
    {
        return in_array(self::normalizeHost($host), array_map([self::class, 'normalizeHost'], config('tenancy.central_domains', [])), true);
    }

    public function standaloneAgency(): ?Agency
    {
        $slug = config('tenancy.standalone_agency');

        return $slug ? Agency::query()->where('slug', $slug)->first() : null;
    }

    public function resolveHost(string $host): ?Agency
    {
        $host = self::normalizeHost($host);

        if ($host === '' || $this->isCentralHost($host)) {
            return null;
        }

        $agencyId = Cache::remember(self::cacheKey($host), config('tenancy.domain_cache_ttl', 300), function () use ($host) {
            return $this->context->withoutTenancy(fn () => AgencyDomain::query()
                ->where('domain', $host)
                ->whereNotNull('verified_at')
                ->value('agency_id')) ?? 0; // cache misses too (0 = none)
        });

        return $agencyId ? Agency::query()->find($agencyId) : null;
    }

    public static function cacheKey(string $host): string
    {
        return 'tenancy:host:'.self::normalizeHost($host);
    }

    public static function forgetHost(string $host): void
    {
        Cache::forget(self::cacheKey($host));
    }
}
