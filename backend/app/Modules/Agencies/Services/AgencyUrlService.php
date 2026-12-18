<?php

namespace App\Modules\Agencies\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Tenancy\TenantContext;

/**
 * Builds absolute frontend URLs from DATABASE state (verified primary domain)
 * or configuration — never from the request Host header, preventing host-header
 * poisoning of links in e-mails (e.g. password resets).
 */
class AgencyUrlService
{
    public function __construct(private readonly TenantContext $context) {}

    public function frontendBase(?Agency $agency = null): string
    {
        $central = (string) config('platform.frontend_url');
        if ($agency === null) {
            return $central;
        }

        $domain = $this->context->withoutTenancy(fn () => AgencyDomain::query()
            ->where('agency_id', $agency->getKey())
            ->whereNotNull('verified_at')
            ->orderByDesc('is_primary')
            ->value('domain'));

        if ($domain === null) {
            return $central;
        }

        $parts = parse_url($central);
        $scheme = $parts['scheme'] ?? 'https';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$domain}{$port}";
    }
}
