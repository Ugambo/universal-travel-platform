<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('agency.can:bookings.view') (after tenant.staff). Any listed permission suffices. */
class RequireAgencyPermission
{
    public function __construct(private readonly AccessControl $access, private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $agency = $this->context->require();

        foreach ($permissions as $permission) {
            if ($this->access->agencyCan($request->user(), $agency, $permission)) {
                return $next($request);
            }
        }

        throw ApiException::forbidden('You do not have permission to perform this action.', 'permission_denied');
    }
}
