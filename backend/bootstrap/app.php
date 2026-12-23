<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\SecurityHeaders;
use App\Modules\Identity\Http\Middleware\RequireAgencyPermission;
use App\Modules\Identity\Http\Middleware\RequirePlatformPermission;
use App\Modules\Tenancy\Exceptions\CrossTenantWriteAttempt;
use App\Modules\Tenancy\Exceptions\TenantContextMissing;
use App\Modules\Tenancy\Http\Middleware\AuthorizeAgencyStaff;
use App\Modules\Tenancy\Http\Middleware\AuthorizeTenantCustomer;
use App\Modules\Tenancy\Http\Middleware\RequirePublicTenant;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware([ResolveTenant::class, 'throttle:api'])->group(base_path('routes/site.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->throttleApi('api');
        $middleware->api(prepend: [ResolveTenant::class]);
        $middleware->prepend(AssignRequestId::class);
        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'tenant.public' => RequirePublicTenant::class,
            'tenant.staff' => AuthorizeAgencyStaff::class,
            'tenant.customer' => AuthorizeTenantCustomer::class,
            'agency.can' => RequireAgencyPermission::class,
            'platform.can' => RequirePlatformPermission::class,
        ]);

        // Tenant authorisation must run BEFORE route model binding, so that bound
        // models are resolved through the (fail-closed) agency scope of the
        // correct tenant.
        $middleware->prependToPriorityList(SubstituteBindings::class, AuthorizeAgencyStaff::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, AuthorizeTenantCustomer::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequirePublicTenant::class);
        // Permission checks also run before binding: someone without the permission must get
        // 403 whether or not the id exists, so ids cannot be probed (no 404/403 oracle).
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireAgencyPermission::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequirePlatformPermission::class);

        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sends reported exceptions to Sentry when SENTRY_LARAVEL_DSN is set (a no-op otherwise).
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return response()->json(['message' => 'Unauthenticated.', 'code' => 'unauthenticated'], 401);
        });
        $exceptions->render(function (AuthorizationException $e, Request $request) {
            return response()->json(['message' => 'This action is not allowed.', 'code' => 'forbidden'], 403);
        });
        // Never reveal model class names or whether a record exists in another agency.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Resource not found.', 'code' => 'not_found'], 404);
            }
        });
        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            return response()->json(['message' => 'Resource not found.', 'code' => 'not_found'], 404);
        });
        $exceptions->render(function (TenantContextMissing|CrossTenantWriteAttempt $e, Request $request) {
            report($e);

            return response()->json(['message' => 'The request could not be completed.', 'code' => 'tenant_violation'], 500);
        });
    })->create();
