<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Services\AccessControl;
use App\Modules\Platform\Support\PlatformSettings;
use App\Support\Http\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('platform.can:platform.agencies.manage'). */
class RequirePlatformPermission
{
    public function __construct(private readonly AccessControl $access) {}

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user?->isPlatformUser() || ! $user->isActive()) {
            throw ApiException::forbidden('Platform administrator access is required.', 'platform_required');
        }
        if (PlatformSettings::requiresAdminTwoFactor() && ! $user->hasTwoFactorEnabled()) {
            throw ApiException::forbidden('Two-step sign-in is required for platform administrators. Turn it on in My account to continue.', 'two_factor_setup_required');
        }

        foreach ($permissions as $permission) {
            if ($this->access->platformCan($user, $permission)) {
                return $next($request);
            }
        }

        throw ApiException::forbidden('You do not have permission to perform this action.', 'permission_denied');
    }
}
