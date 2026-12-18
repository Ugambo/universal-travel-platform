<?php

return [
    /*
    | Deployment mode.
    |  - "multi":  SaaS mode. Many agencies share this deployment; the tenant is
    |             resolved per request from a verified domain / subdomain.
    |  - "single": Standalone white-label mode. Every public request resolves to
    |             the agency identified by TENANCY_STANDALONE_AGENCY (slug).
    */
    'mode' => env('TENANCY_MODE', 'multi'),

    'standalone_agency' => env('TENANCY_STANDALONE_AGENCY'),

    // Hosts that serve the central platform (super admin, agency sign-up).
    // Requests to these hosts have no tenant unless an authenticated staff
    // member selects one with the X-Agency-Id header (membership verified).
    'central_domains' => array_filter(array_map('trim', explode(',', (string) env('PLATFORM_CENTRAL_DOMAINS', 'localhost')))),

    // Agencies receive "{slug}.{base_domain}" as a platform subdomain.
    'base_domain' => env('PLATFORM_BASE_DOMAIN', 'localhost'),

    // When true, the SPA may send "X-Tenant-Domain" to select which agency
    // site to render (useful in development, or when the SPA is served from a
    // CDN host that differs from the agency host). The value is only ever
    // matched against *verified* agency domains, so it can select public data
    // but never grants access: authenticated routes still verify membership.
    'trust_tenant_header' => (bool) env('TENANCY_TRUST_TENANT_HEADER', false),

    // Seconds to cache host -> agency lookups.
    'domain_cache_ttl' => (int) env('TENANCY_DOMAIN_CACHE_TTL', 300),

    // TXT record prefix used to verify custom domains: _utp-verification.<domain>
    'verification_record_prefix' => env('TENANCY_VERIFICATION_PREFIX', '_utp-verification'),

    // Slugs that cannot be used as agency subdomains.
    'reserved_slugs' => ['www', 'app', 'api', 'admin', 'platform', 'mail', 'static', 'cdn', 'assets', 'status', 'help', 'support', 'docs'],
];
