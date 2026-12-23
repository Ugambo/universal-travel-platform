<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Agency administration endpoints. Must run after auth:sanctum.
 *
 * The agency is taken from the verified domain, or — on the central host — from
 * the X-Agency-Id header (agency UUID). Either way the authenticated user must
 * hold an ACTIVE membership of that agency; a header value is never trusted on
 * its own.
 */
class AuthorizeAgencyStaff
{
    public const HEADER = 'X-Agency-Id';

    public function __construct(private readonly TenantContext $context, private readonly AccessControl $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isStaff()) {
            throw ApiException::forbidden('Agency staff access is required.', 'staff_required');
        }

        $agency = $this->context->agency();
        $requested = (string) $request->headers->get(self::HEADER, '');

        // On an agency's own domain the host decides. A header naming a different
        // agency is contradictory client state: refuse rather than silently ignore it.
        if ($agency !== null && $requested !== '' && ! hash_equals($agency->uuid, $requested)) {
            throw ApiException::forbidden('You do not have access to this agency.', 'not_a_member');
        }

        if ($agency === null) {
            $uuid = $requested;
            if ($uuid === '') {
                throw new ApiException('Select an agency (X-Agency-Id header).', 'agency_required', 400);
            }
            $agency = Agency::query()->where('uuid', $uuid)->first();
        }

        // Same response whether the agency does not exist or the user is not a member:
        // never reveal the existence of other agencies.
        $membership = $agency ? $this->access->activeMembership($user, $agency) : null;
        if ($membership === null) {
            throw ApiException::forbidden('You do not have access to this agency.', 'not_a_member');
        }

        if ($agency->isSuspended()) {
            throw ApiException::forbidden('This agency account is suspended. Contact platform support.', 'agency_suspended');
        }

        if ($agency->require_two_factor && ! $user->hasTwoFactorEnabled()) {
            throw ApiException::forbidden('This agency requires two-step sign-in. Turn it on in My account to continue.', 'two_factor_setup_required');
        }

        if (! $this->context->has()) {
            $this->context->set($agency, 'header');
        }

        $request->attributes->set('agency_membership', $membership);

        return $next($request);
    }
}
