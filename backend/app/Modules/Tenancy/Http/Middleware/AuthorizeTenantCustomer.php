<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Models\User;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Customer portal endpoints: the customer must belong to the resolved agency. */
class AuthorizeTenantCustomer
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isCustomer() || ! $user->isActive() || $this->context->id() === null || (int) $user->agency_id !== $this->context->id()) {
            throw ApiException::forbidden('Customer access to this agency is required.', 'customer_required');
        }

        return $next($request);
    }
}
