<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Public agency endpoints: a tenant must be resolved and its website live. */
class RequirePublicTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $agency = $this->context->agency();

        if ($agency === null) {
            throw new ApiException('This endpoint is only available on an agency website.', 'tenant_required', 404);
        }

        if (! $agency->isPubliclyVisible()) {
            throw new ApiException('This agency website is not currently available.', 'tenant_unavailable', 503);
        }

        return $next($request);
    }
}
