<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantResolver;
use App\Support\Http\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every API request. Resolves the agency from the verified host (or the
 * standalone configuration). Central hosts resolve to "no tenant". Unknown
 * non-central hosts are rejected so that an unregistered domain can never
 * silently fall through to platform behaviour.
 */
class ResolveTenant
{
    public const HEADER = 'X-Tenant-Domain';

    public function __construct(private readonly TenantContext $context, private readonly TenantResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->clear();

        try {
            $this->resolve($request);

            return $next($request);
        } finally {
            $this->context->clear();
        }
    }

    private function resolve(Request $request): void
    {
        if ($this->resolver->isStandalone()) {
            $agency = $this->resolver->standaloneAgency();
            if ($agency === null) {
                throw new ApiException('The standalone agency is not configured.', 'tenant_not_configured', 503);
            }
            $this->context->set($agency, 'standalone');

            return;
        }

        $headerHost = config('tenancy.trust_tenant_header') ? $request->headers->get(self::HEADER) : null;
        $host = $headerHost ?: $request->getHost();

        if ($this->resolver->isCentralHost($host)) {
            return;
        }

        $agency = $this->resolver->resolveHost($host);

        if ($agency === null) {
            throw new ApiException('No agency is configured for this domain.', 'tenant_not_found', 404);
        }

        $this->context->set($agency, 'domain');
    }
}
