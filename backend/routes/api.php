<?php

use App\Http\Controllers\HealthController;
use App\Modules\Agencies\Http\Controllers\AgencyAdminController;
use App\Modules\Agencies\Http\Controllers\AgencyDomainController;
use App\Modules\Agencies\Http\Controllers\AgencySignupController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Customers\Http\Controllers\CustomerController;
use App\Modules\Customers\Http\Controllers\CustomerPortalController;
use App\Modules\Enquiries\Http\Controllers\EnquiryController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\RoleController;
use App\Modules\Identity\Http\Controllers\StaffController;
use App\Modules\Platform\Http\Controllers\PlanController;
use App\Modules\Platform\Http\Controllers\PlatformAgencyController;
use App\Modules\Platform\Http\Controllers\PlatformOverviewController;
use App\Modules\Platform\Http\Controllers\SetupController;
use App\Modules\Website\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

/*
| Versioned REST API. Every request first passes ResolveTenant (bootstrap/app.php),
| which sets the agency from the verified host, or none on central hosts.
|
| Middleware aliases:
|   tenant.public    agency website must be resolved and live
|   tenant.staff     authenticated staff with an active membership of the agency
|   tenant.customer  authenticated customer of the resolved agency
|   agency.can:x     agency permission x
|   platform.can:x   platform permission x
*/

Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class);
    Route::get('site', SiteController::class);
    Route::get('plans', [PlanController::class, 'publicIndex']);

    Route::get('setup/status', [SetupController::class, 'status']);
    Route::post('setup', [SetupController::class, 'install'])->middleware('throttle:auth');

    Route::post('agencies/register', AgencySignupController::class)->middleware('throttle:auth');
    Route::post('contact', [EnquiryController::class, 'submit'])->middleware(['tenant.public', 'throttle:public-forms']);

    // --- Authentication -------------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('login', [AuthController::class, 'login']);
            Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
            Route::post('reset-password', [AuthController::class, 'resetPassword']);
            Route::post('register', [AuthController::class, 'register'])->middleware('tenant.public');
        });
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::put('profile', [AuthController::class, 'updateProfile']);
            Route::put('password', [AuthController::class, 'changePassword']);
        });
    });

    // --- Customer portal ------------------------------------------------------
    Route::prefix('customer')->middleware(['tenant.public', 'auth:sanctum', 'tenant.customer'])->group(function () {
        Route::get('profile', [CustomerPortalController::class, 'show']);
        Route::put('profile', [CustomerPortalController::class, 'update']);
    });

    // --- Agency administration ------------------------------------------------
    Route::prefix('agency')->middleware(['auth:sanctum', 'tenant.staff'])->group(function () {
        Route::get('context', [AgencyAdminController::class, 'context']);

        Route::put('profile', [AgencyAdminController::class, 'updateProfile'])->middleware('agency.can:settings.manage');
        Route::get('settings', [AgencyAdminController::class, 'settings'])->middleware('agency.can:settings.manage,appearance.manage,content.manage');
        Route::put('settings', [AgencyAdminController::class, 'updateSettings'])->middleware('agency.can:settings.manage,appearance.manage,content.manage');
        Route::post('branding', [AgencyAdminController::class, 'uploadBranding'])->middleware(['agency.can:appearance.manage', 'throttle:uploads']);

        Route::get('services', [AgencyAdminController::class, 'services']);
        Route::put('services/{service}', [AgencyAdminController::class, 'updateService'])->middleware('agency.can:settings.manage');

        Route::middleware('agency.can:settings.manage')->group(function () {
            Route::get('domains', [AgencyDomainController::class, 'index']);
            Route::post('domains', [AgencyDomainController::class, 'store']);
            Route::post('domains/{domain}/verify', [AgencyDomainController::class, 'verify'])->middleware('throttle:10,1');
            Route::post('domains/{domain}/primary', [AgencyDomainController::class, 'makePrimary']);
            Route::delete('domains/{domain}', [AgencyDomainController::class, 'destroy']);
        });

        Route::get('customers', [CustomerController::class, 'index'])->middleware('agency.can:customers.view');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->middleware('agency.can:customers.view');
        Route::post('customers', [CustomerController::class, 'store'])->middleware('agency.can:customers.manage');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->middleware('agency.can:customers.manage');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->middleware('agency.can:customers.manage');

        Route::get('enquiries', [EnquiryController::class, 'index'])->middleware('agency.can:customers.view,bookings.view');
        Route::put('enquiries/{enquiry}', [EnquiryController::class, 'update'])->middleware('agency.can:customers.manage,bookings.update');

        Route::get('staff', [StaffController::class, 'index'])->middleware('agency.can:staff.view,staff.manage');
        Route::post('staff', [StaffController::class, 'store'])->middleware('agency.can:staff.manage');
        Route::put('staff/{membership}', [StaffController::class, 'update'])->middleware('agency.can:staff.manage');
        Route::delete('staff/{membership}', [StaffController::class, 'destroy'])->middleware('agency.can:staff.manage');

        Route::get('roles', [RoleController::class, 'index'])->middleware('agency.can:staff.view,staff.manage,roles.manage');
        Route::post('roles', [RoleController::class, 'store'])->middleware('agency.can:roles.manage');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('agency.can:roles.manage');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('agency.can:roles.manage');

        Route::get('audit-logs', [AuditLogController::class, 'agency'])->middleware('agency.can:audit.view');
    });

    // --- Platform administration ----------------------------------------------
    Route::prefix('admin')->middleware('auth:sanctum')->group(function () {
        Route::get('overview', PlatformOverviewController::class)->middleware('platform.can:platform.dashboard.view');

        Route::get('agencies', [PlatformAgencyController::class, 'index'])->middleware('platform.can:platform.agencies.view');
        Route::get('agencies/{agency}', [PlatformAgencyController::class, 'show'])->middleware('platform.can:platform.agencies.view');
        Route::middleware('platform.can:platform.agencies.manage')->group(function () {
            Route::post('agencies', [PlatformAgencyController::class, 'store']);
            Route::put('agencies/{agency}', [PlatformAgencyController::class, 'update']);
            Route::post('agencies/{agency}/verify', [PlatformAgencyController::class, 'verify']);
            Route::post('agencies/{agency}/suspend', [PlatformAgencyController::class, 'suspend']);
            Route::post('agencies/{agency}/reactivate', [PlatformAgencyController::class, 'reactivate']);
        });
        Route::put('agencies/{agency}/subscription', [PlatformAgencyController::class, 'changeSubscription'])->middleware('platform.can:platform.subscriptions.manage');

        Route::get('plans', [PlanController::class, 'index'])->middleware('platform.can:platform.plans.manage,platform.agencies.view');
        Route::post('plans', [PlanController::class, 'store'])->middleware('platform.can:platform.plans.manage');
        Route::put('plans/{plan}', [PlanController::class, 'update'])->middleware('platform.can:platform.plans.manage');

        Route::get('audit-logs', [AuditLogController::class, 'platform'])->middleware('platform.can:platform.audit.view');
    });
});
