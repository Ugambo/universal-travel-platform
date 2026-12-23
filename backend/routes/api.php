<?php

use App\Http\Controllers\HealthController;
use App\Modules\Agencies\Http\Controllers\AgencyAdminController;
use App\Modules\Agencies\Http\Controllers\AgencyDomainController;
use App\Modules\Agencies\Http\Controllers\AgencySignupController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Bookings\Http\Controllers\BookingController;
use App\Modules\Bookings\Http\Controllers\CustomerBookingController;
use App\Modules\Bookings\Http\Controllers\DashboardController;
use App\Modules\Bookings\Http\Controllers\ExportController;
use App\Modules\Bookings\Http\Controllers\PublicBookingController;
use App\Modules\Bookings\Http\Controllers\QuotationController;
use App\Modules\Catalogue\Http\Controllers\DestinationController;
use App\Modules\Catalogue\Http\Controllers\MediaUploadController;
use App\Modules\Catalogue\Http\Controllers\PackageCategoryController;
use App\Modules\Catalogue\Http\Controllers\PackageController;
use App\Modules\Catalogue\Http\Controllers\PublicCatalogueController;
use App\Modules\Customers\Http\Controllers\CustomerController;
use App\Modules\Customers\Http\Controllers\CustomerDocumentController;
use App\Modules\Customers\Http\Controllers\CustomerPortalController;
use App\Modules\Customers\Http\Controllers\SavedTravellerController;
use App\Modules\Customers\Models\CustomerDocument;
use App\Modules\Enquiries\Http\Controllers\EnquiryController;
use App\Modules\Flights\Http\Controllers\FlightController;
use App\Modules\Hotels\Http\Controllers\HotelController;
use App\Modules\Hotels\Http\Controllers\PublicHotelController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\AvatarController;
use App\Modules\Identity\Http\Controllers\RoleController;
use App\Modules\Identity\Http\Controllers\StaffController;
use App\Modules\Identity\Http\Controllers\TwoFactorController;
use App\Modules\Insurance\Http\Controllers\InsurancePlanController;
use App\Modules\Insurance\Http\Controllers\PublicInsuranceController;
use App\Modules\Integrations\Http\Controllers\IntegrationController;
use App\Modules\Messaging\Http\Controllers\TextMessageController;
use App\Modules\Operations\Http\Controllers\ClientErrorController;
use App\Modules\Operations\Http\Controllers\SystemStatusController;
use App\Modules\Payments\Http\Controllers\CustomerPaymentController;
use App\Modules\Payments\Http\Controllers\DocumentController;
use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Modules\Payments\Http\Controllers\PaymentGatewayController;
use App\Modules\Payments\Http\Controllers\RefundController;
use App\Modules\Payments\Http\Controllers\WebhookController;
use App\Modules\Platform\Http\Controllers\AgencySubscriptionController;
use App\Modules\Platform\Http\Controllers\AnnouncementController;
use App\Modules\Platform\Http\Controllers\PlanController;
use App\Modules\Platform\Http\Controllers\PlatformAgencyController;
use App\Modules\Platform\Http\Controllers\PlatformOverviewController;
use App\Modules\Platform\Http\Controllers\PlatformSettingsController;
use App\Modules\Platform\Http\Controllers\PlatformSubscriptionController;
use App\Modules\Platform\Http\Controllers\PlatformUserController;
use App\Modules\Platform\Http\Controllers\SetupController;
use App\Modules\Support\Http\Controllers\AgencySupportController;
use App\Modules\Support\Http\Controllers\PlatformSupportController;
use App\Modules\Tenancy\Http\Controllers\CertificateCheckController;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Modules\Visa\Http\Controllers\CustomerVisaController;
use App\Modules\Visa\Http\Controllers\PublicVisaController;
use App\Modules\Visa\Http\Controllers\VisaApplicationController;
use App\Modules\Visa\Http\Controllers\VisaServiceController;
use App\Modules\Website\Http\Controllers\SeoController;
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
    // Infrastructure endpoints answer for any Host (load balancer and container health
    // checks, the TLS terminator's certificate check), so they skip tenant resolution.
    Route::withoutMiddleware(ResolveTenant::class)->group(function () {
        Route::get('health', HealthController::class);
        Route::get('tls/ask', CertificateCheckController::class);
        Route::get('health/details', [SystemStatusController::class, 'monitor'])->middleware('throttle:30,1');
    });
    Route::get('site', SiteController::class);
    // A page's <head> tags for link previews, inserted into index.html by nginx SSI
    // (robots.txt and sitemap.xml are in routes/site.php).
    Route::get('public/page-meta/{path?}', [SeoController::class, 'pageMeta'])->where('path', '.*');
    Route::get('plans', [PlanController::class, 'publicIndex']);

    Route::get('setup/status', [SetupController::class, 'status']);
    Route::post('setup', [SetupController::class, 'install'])->middleware('throttle:auth');

    Route::post('agencies/register', AgencySignupController::class)->middleware('throttle:auth');
    Route::post('contact', [EnquiryController::class, 'submit'])->middleware(['tenant.public', 'throttle:public-forms']);
    Route::post('client-errors', ClientErrorController::class)->middleware('throttle:client-errors');

    // Payment gateway webhooks: authenticated by each agency's own signing secret, not by a session.
    Route::post('webhooks/payments/{gateway}/{agency}', WebhookController::class)->middleware('throttle:webhooks');

    // --- Public catalogue (agency resolved from the host) ------------------------
    Route::middleware('tenant.public')->group(function () {
        Route::get('destinations', [PublicCatalogueController::class, 'destinations']);
        Route::get('destinations/{slug}', [PublicCatalogueController::class, 'destination']);
        Route::get('package-categories', [PublicCatalogueController::class, 'categories']);
        Route::get('packages', [PublicCatalogueController::class, 'packages']);
        Route::get('packages/{slug}', [PublicCatalogueController::class, 'package']);
        Route::post('bookings', PublicBookingController::class)->middleware('throttle:public-forms');
        Route::get('airports', [FlightController::class, 'airports'])->middleware('throttle:60,1');
        Route::get('flights/availability', [FlightController::class, 'availability']);
        Route::post('flights/search', [FlightController::class, 'search'])->middleware('throttle:flight-search');
        Route::get('hotels', [PublicHotelController::class, 'index']);
        Route::get('hotels/{slug}', [PublicHotelController::class, 'show']);
        Route::get('visa', [PublicVisaController::class, 'index']);
        Route::get('visa/{slug}', [PublicVisaController::class, 'show']);
        Route::get('insurance-plans', [PublicInsuranceController::class, 'index']);
    });

    // --- Authentication -------------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::post('two-factor-challenge', [TwoFactorController::class, 'challenge'])->middleware('throttle:two-factor');
        Route::middleware('throttle:auth')->group(function () {
            Route::post('login', [AuthController::class, 'login']);
            Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
            Route::post('reset-password', [AuthController::class, 'resetPassword']);
            Route::post('register', [AuthController::class, 'register'])->middleware('tenant.public');
            Route::post('verify-email', [AuthController::class, 'verifyEmail'])->middleware('tenant.public');
        });
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::put('profile', [AuthController::class, 'updateProfile']);
            Route::get('avatar', [AvatarController::class, 'show']);
            Route::post('avatar', [AvatarController::class, 'store'])->middleware('throttle:uploads');
            Route::delete('avatar', [AvatarController::class, 'destroy']);
            Route::put('password', [AuthController::class, 'changePassword']);
            Route::get('two-factor', [TwoFactorController::class, 'show']);
            Route::middleware('throttle:two-factor-settings')->group(function () {
                Route::post('two-factor', [TwoFactorController::class, 'enable']);
                Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm']);
                Route::post('two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes']);
                Route::delete('two-factor', [TwoFactorController::class, 'disable']);
            });
            Route::post('verify-email/resend', [AuthController::class, 'resendVerification'])->middleware(['tenant.public', 'tenant.customer', 'throttle:auth']);
        });
    });

    // --- Customer portal ------------------------------------------------------
    Route::prefix('customer')->middleware(['tenant.public', 'auth:sanctum', 'tenant.customer'])->group(function () {
        Route::get('profile', [CustomerPortalController::class, 'show']);
        Route::put('profile', [CustomerPortalController::class, 'update']);
        Route::post('documents/{type}', [CustomerDocumentController::class, 'ownStore'])->whereIn('type', CustomerDocument::TYPES)->middleware('throttle:uploads');
        Route::get('documents/{type}', [CustomerDocumentController::class, 'ownShow'])->whereIn('type', CustomerDocument::TYPES)->middleware('throttle:documents');
        Route::delete('documents/{type}', [CustomerDocumentController::class, 'ownDestroy'])->whereIn('type', CustomerDocument::TYPES);
        Route::get('travellers', [SavedTravellerController::class, 'index']);
        Route::post('travellers', [SavedTravellerController::class, 'store']);
        Route::put('travellers/{traveller}', [SavedTravellerController::class, 'update'])->whereNumber('traveller');
        Route::delete('travellers/{traveller}', [SavedTravellerController::class, 'destroy'])->whereNumber('traveller');
        Route::get('bookings', [CustomerBookingController::class, 'index']);
        Route::get('bookings/{reference}', [CustomerBookingController::class, 'show']);
        Route::put('bookings/{reference}/travellers', [CustomerBookingController::class, 'travellers']);
        Route::post('bookings/{reference}/quotations/{quotation}/respond', [CustomerBookingController::class, 'respond'])->whereNumber('quotation');
        Route::get('bookings/{reference}/payment-options', [CustomerPaymentController::class, 'options']);
        Route::post('bookings/{reference}/payments', [CustomerPaymentController::class, 'store'])->middleware('throttle:payments');
        Route::post('bookings/{reference}/payments/{payment}/verify', [CustomerPaymentController::class, 'verify'])->middleware('throttle:payments');
        Route::post('bookings/{reference}/refund-requests', [CustomerPaymentController::class, 'requestRefund'])->middleware('throttle:public-forms');
        Route::get('visa-applications', [CustomerVisaController::class, 'index']);
        Route::post('visa-applications', [CustomerVisaController::class, 'store'])->middleware('throttle:public-forms');
        Route::get('visa-applications/{reference}', [CustomerVisaController::class, 'show']);
        Route::post('visa-applications/{reference}/documents', [CustomerVisaController::class, 'uploadDocument'])->middleware('throttle:uploads');
        Route::post('visa-applications/{reference}/documents/from-profile', [CustomerVisaController::class, 'documentFromProfile'])->middleware('throttle:uploads');
        Route::delete('visa-applications/{reference}/documents/{document}', [CustomerVisaController::class, 'removeDocument'])->whereNumber('document');
        Route::get('visa-applications/{reference}/documents/{document}', [CustomerVisaController::class, 'downloadDocument'])->whereNumber('document')->middleware('throttle:documents');
        Route::post('visa-applications/{reference}/resubmit', [CustomerVisaController::class, 'resubmit']);
        Route::post('visa-applications/{reference}/withdraw', [CustomerVisaController::class, 'withdraw']);
        Route::middleware('throttle:documents')->group(function () {
            Route::get('bookings/{reference}/quotations/{quotation}/pdf', [DocumentController::class, 'customerQuotation'])->whereNumber('quotation');
            Route::get('bookings/{reference}/invoice', [DocumentController::class, 'customerInvoice']);
            Route::get('bookings/{reference}/confirmation', [DocumentController::class, 'customerConfirmation']);
            Route::get('bookings/{reference}/payments/{payment}/receipt', [DocumentController::class, 'customerReceipt']);
        });
    });

    // --- Agency administration ------------------------------------------------
    Route::prefix('agency')->middleware(['auth:sanctum', 'tenant.staff'])->group(function () {
        Route::get('context', [AgencyAdminController::class, 'context']);
        Route::get('announcements', [AnnouncementController::class, 'forAgency']);

        Route::middleware('agency.can:support.request')->group(function () {
            Route::get('support-requests', [AgencySupportController::class, 'index']);
            Route::post('support-requests', [AgencySupportController::class, 'store'])->middleware('throttle:10,60');
            Route::get('support-requests/{reference}', [AgencySupportController::class, 'show']);
            Route::post('support-requests/{reference}/messages', [AgencySupportController::class, 'reply'])->middleware('throttle:30,1');
            Route::post('support-requests/{reference}/close', [AgencySupportController::class, 'close']);
        });
        Route::get('dashboard', DashboardController::class)->middleware('agency.can:dashboard.view');
        Route::get('exports/{type}', ExportController::class)->middleware(['agency.can:reports.view', 'throttle:exports']);

        Route::put('profile', [AgencyAdminController::class, 'updateProfile'])->middleware('agency.can:settings.manage');
        Route::put('security', [AgencyAdminController::class, 'updateSecurity'])->middleware('agency.can:settings.manage');
        Route::get('settings', [AgencyAdminController::class, 'settings'])->middleware('agency.can:settings.manage,appearance.manage,content.manage,payment_gateways.manage');
        Route::put('settings', [AgencyAdminController::class, 'updateSettings'])->middleware('agency.can:settings.manage,appearance.manage,content.manage,payment_gateways.manage');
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
        Route::get('customers/{customer}/avatar', [AvatarController::class, 'customer'])->middleware('agency.can:customers.view');
        // Identity documents: opening needs customers.view_sensitive; changing needs that and customers.manage.
        Route::get('customers/{customer}/documents/{type}', [CustomerDocumentController::class, 'show'])->whereIn('type', CustomerDocument::TYPES)->middleware(['agency.can:customers.view_sensitive', 'throttle:documents']);
        Route::post('customers/{customer}/documents/{type}', [CustomerDocumentController::class, 'store'])->whereIn('type', CustomerDocument::TYPES)->middleware(['agency.can:customers.manage', 'agency.can:customers.view_sensitive', 'throttle:uploads']);
        Route::delete('customers/{customer}/documents/{type}', [CustomerDocumentController::class, 'destroy'])->whereIn('type', CustomerDocument::TYPES)->middleware(['agency.can:customers.manage', 'agency.can:customers.view_sensitive']);
        Route::get('customers/{customer}/travellers', [SavedTravellerController::class, 'forCustomer'])->middleware('agency.can:customers.view,bookings.update');
        Route::post('customers', [CustomerController::class, 'store'])->middleware('agency.can:customers.manage');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->middleware('agency.can:customers.manage');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->middleware('agency.can:customers.manage');

        Route::get('enquiries', [EnquiryController::class, 'index'])->middleware('agency.can:customers.view,bookings.view');
        Route::put('enquiries/{enquiry}', [EnquiryController::class, 'update'])->middleware('agency.can:customers.manage,bookings.update');

        Route::get('staff', [StaffController::class, 'index'])->middleware('agency.can:staff.view,staff.manage');
        Route::post('staff', [StaffController::class, 'store'])->middleware('agency.can:staff.manage');
        Route::put('staff/{membership}', [StaffController::class, 'update'])->middleware('agency.can:staff.manage');
        Route::delete('staff/{membership}', [StaffController::class, 'destroy'])->middleware('agency.can:staff.manage');
        Route::delete('staff/{membership}/two-factor', [StaffController::class, 'resetTwoFactor'])->whereNumber('membership')->middleware('agency.can:staff.manage');

        Route::get('roles', [RoleController::class, 'index'])->middleware('agency.can:staff.view,staff.manage,roles.manage');
        Route::post('roles', [RoleController::class, 'store'])->middleware('agency.can:roles.manage');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('agency.can:roles.manage');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('agency.can:roles.manage');

        Route::get('audit-logs', [AuditLogController::class, 'agency'])->middleware('agency.can:audit.view');

        Route::post('media', MediaUploadController::class)->middleware(['agency.can:packages.manage,destinations.manage,content.manage,appearance.manage,services.manage', 'throttle:uploads']);

        Route::middleware('agency.can:destinations.manage')->group(function () {
            Route::get('destinations', [DestinationController::class, 'index']);
            Route::post('destinations', [DestinationController::class, 'store']);
            Route::get('destinations/{destination}', [DestinationController::class, 'show']);
            Route::put('destinations/{destination}', [DestinationController::class, 'update']);
            Route::delete('destinations/{destination}', [DestinationController::class, 'destroy']);
        });
        // Package editors pick destinations from this list without needing destinations.manage.
        Route::get('destination-options', [DestinationController::class, 'options'])
            ->middleware('agency.can:packages.manage,destinations.manage,bookings.create,services.manage');

        Route::get('package-categories', [PackageCategoryController::class, 'index'])->middleware('agency.can:packages.manage,bookings.create');
        Route::middleware('agency.can:packages.manage')->group(function () {
            Route::post('package-categories', [PackageCategoryController::class, 'store']);
            Route::put('package-categories/{category}', [PackageCategoryController::class, 'update']);
            Route::delete('package-categories/{category}', [PackageCategoryController::class, 'destroy']);

            Route::post('packages', [PackageController::class, 'store']);
            Route::put('packages/{package}', [PackageController::class, 'update']);
            Route::delete('packages/{package}', [PackageController::class, 'destroy']);
        });
        Route::get('packages', [PackageController::class, 'index'])->middleware('agency.can:packages.manage,bookings.create');
        Route::get('packages/{package}', [PackageController::class, 'show'])->middleware('agency.can:packages.manage,bookings.create');

        Route::get('bookings', [BookingController::class, 'index'])->middleware('agency.can:bookings.view');
        Route::get('bookings/{booking}', [BookingController::class, 'show'])->middleware('agency.can:bookings.view');
        Route::post('bookings', [BookingController::class, 'store'])->middleware('agency.can:bookings.create');
        Route::put('bookings/{booking}', [BookingController::class, 'update'])->middleware('agency.can:bookings.update');
        Route::delete('bookings/{booking}', [BookingController::class, 'destroy'])->middleware('agency.can:bookings.cancel');
        // Per-target permission (update / confirm / cancel) is checked in the controller.
        Route::post('bookings/{booking}/status', [BookingController::class, 'transition'])->middleware('agency.can:bookings.update,bookings.confirm,bookings.cancel');
        Route::put('bookings/{booking}/travellers', [BookingController::class, 'travellers'])->middleware('agency.can:bookings.update');
        Route::put('bookings/{booking}/supplier-references', [BookingController::class, 'supplierReferences'])->middleware('agency.can:bookings.update');

        Route::middleware('agency.can:quotations.manage')->group(function () {
            Route::post('bookings/{booking}/quotations', [QuotationController::class, 'store']);
            Route::put('quotations/{quotation}', [QuotationController::class, 'update']);
            Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy']);
            Route::post('quotations/{quotation}/send', [QuotationController::class, 'send']);
            Route::post('quotations/{quotation}/respond', [QuotationController::class, 'respond']);
        });

        // --- Payments ---------------------------------------------------------
        Route::middleware('agency.can:payment_gateways.manage')->group(function () {
            Route::get('payment-gateways', [PaymentGatewayController::class, 'index']);
            Route::put('payment-gateways/{gateway}', [PaymentGatewayController::class, 'update']);
            Route::post('payment-gateways/{gateway}/check', [PaymentGatewayController::class, 'check'])->middleware('throttle:10,1');
            Route::delete('payment-gateways/{gateway}', [PaymentGatewayController::class, 'destroy']);
        });
        Route::get('payments', [PaymentController::class, 'index'])->middleware('agency.can:payments.view');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->middleware('agency.can:payments.view');
        Route::post('payments/{payment}/verify', [PaymentController::class, 'verify'])->middleware(['agency.can:payments.view,payments.record', 'throttle:payments']);
        Route::post('payments/{payment}/void', [PaymentController::class, 'void'])->middleware('agency.can:payments.record');
        Route::post('payments/{payment}/refunds', [PaymentController::class, 'refund'])->middleware('agency.can:refunds.process');
        Route::post('bookings/{booking}/payments', [PaymentController::class, 'record'])->middleware('agency.can:payments.record');
        Route::post('bookings/{booking}/payment-request', [PaymentController::class, 'requestPayment'])->middleware('agency.can:payments.record');
        Route::get('refunds', [RefundController::class, 'index'])->middleware('agency.can:payments.view,refunds.process');
        Route::middleware('agency.can:refunds.process')->group(function () {
            Route::post('refunds/{refund}/approve', [RefundController::class, 'approve']);
            Route::post('refunds/{refund}/reject', [RefundController::class, 'reject']);
            Route::post('refunds/{refund}/refresh', [RefundController::class, 'refresh'])->middleware('throttle:payments');
        });

        Route::middleware('agency.can:subscription.manage')->group(function () {
            Route::get('subscription', [AgencySubscriptionController::class, 'show']);
            Route::post('subscription/change', [AgencySubscriptionController::class, 'change'])->middleware('throttle:10,1');
            Route::post('subscription/renewal', [AgencySubscriptionController::class, 'renewal'])->middleware('throttle:10,1');
            Route::delete('subscription/change', [AgencySubscriptionController::class, 'withdraw']);
            Route::post('subscription/cancel', [AgencySubscriptionController::class, 'cancel']);
            Route::post('subscription/resume', [AgencySubscriptionController::class, 'resume']);
        });
        Route::middleware('agency.can:integrations.manage')->group(function () {
            Route::get('integrations', [IntegrationController::class, 'index']);
            Route::put('integrations/{provider}', [IntegrationController::class, 'update']);
            Route::post('integrations/{provider}/check', [IntegrationController::class, 'check'])->middleware('throttle:10,1');
            Route::delete('integrations/{provider}', [IntegrationController::class, 'destroy']);
            Route::get('text-messages', TextMessageController::class);
        });
        Route::get('airports', [FlightController::class, 'airports'])->middleware('throttle:60,1');
        Route::get('hotel-options', [HotelController::class, 'options'])->middleware('agency.can:services.manage,bookings.view');
        Route::get('hotels', [HotelController::class, 'index'])->middleware('agency.can:services.manage,bookings.view');
        Route::get('hotels/{hotel}', [HotelController::class, 'show'])->middleware('agency.can:services.manage,bookings.view');
        Route::middleware('agency.can:services.manage')->group(function () {
            Route::post('hotels', [HotelController::class, 'store']);
            Route::put('hotels/{hotel}', [HotelController::class, 'update']);
            Route::delete('hotels/{hotel}', [HotelController::class, 'destroy']);
        });

        Route::get('insurance-options', [InsurancePlanController::class, 'options'])->middleware('agency.can:services.manage,bookings.view');
        Route::get('insurance-plans', [InsurancePlanController::class, 'index'])->middleware('agency.can:services.manage,bookings.view');
        Route::get('insurance-plans/{insurancePlan}', [InsurancePlanController::class, 'show'])->middleware('agency.can:services.manage,bookings.view');
        Route::middleware('agency.can:services.manage')->group(function () {
            Route::post('insurance-plans', [InsurancePlanController::class, 'store']);
            Route::put('insurance-plans/{insurancePlan}', [InsurancePlanController::class, 'update']);
            Route::delete('insurance-plans/{insurancePlan}', [InsurancePlanController::class, 'destroy']);
        });
        Route::get('visa-options', [VisaServiceController::class, 'options'])->middleware('agency.can:services.manage,visa.manage');
        Route::get('visa-services', [VisaServiceController::class, 'index'])->middleware('agency.can:services.manage,visa.manage');
        Route::get('visa-services/{visaService}', [VisaServiceController::class, 'show'])->middleware('agency.can:services.manage,visa.manage');
        Route::middleware('agency.can:services.manage')->group(function () {
            Route::post('visa-services', [VisaServiceController::class, 'store']);
            Route::put('visa-services/{visaService}', [VisaServiceController::class, 'update']);
            Route::delete('visa-services/{visaService}', [VisaServiceController::class, 'destroy']);
        });
        Route::middleware('agency.can:visa.manage')->group(function () {
            Route::get('visa-applications', [VisaApplicationController::class, 'index']);
            Route::post('visa-applications', [VisaApplicationController::class, 'store']);
            Route::get('visa-applications/{application}', [VisaApplicationController::class, 'show']);
            Route::put('visa-applications/{application}', [VisaApplicationController::class, 'update']);
            Route::post('visa-applications/{application}/status', [VisaApplicationController::class, 'status']);
            Route::post('visa-applications/{application}/fee-request', [VisaApplicationController::class, 'requestFees']);
            Route::post('visa-applications/{application}/documents', [VisaApplicationController::class, 'uploadDocument'])->middleware('throttle:uploads');
            Route::post('visa-applications/{application}/documents/from-profile', [VisaApplicationController::class, 'documentFromProfile'])->middleware(['agency.can:customers.view_sensitive', 'throttle:uploads']);
            Route::put('visa-applications/{application}/documents/{document}', [VisaApplicationController::class, 'reviewDocument'])->whereNumber('document');
            Route::get('visa-applications/{application}/documents/{document}', [VisaApplicationController::class, 'downloadDocument'])->whereNumber('document')->middleware('throttle:documents');
        });
        Route::get('flights/availability', [FlightController::class, 'staffAvailability'])->middleware('agency.can:bookings.view,quotations.manage');
        Route::post('flights/search', [FlightController::class, 'staffSearch'])->middleware(['agency.can:bookings.view,quotations.manage', 'throttle:flight-search']);

        Route::middleware('throttle:documents')->group(function () {
            Route::get('quotations/{quotation}/pdf', [DocumentController::class, 'staffQuotation'])->middleware('agency.can:quotations.manage,bookings.view');
            Route::get('bookings/{booking}/invoice', [DocumentController::class, 'staffInvoice'])->middleware('agency.can:invoices.manage,payments.view,bookings.view');
            Route::get('bookings/{booking}/confirmation', [DocumentController::class, 'staffConfirmation'])->middleware('agency.can:bookings.view');
            Route::get('payments/{payment}/receipt', [DocumentController::class, 'staffReceipt'])->middleware('agency.can:invoices.manage,payments.view');
        });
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
        Route::middleware('platform.can:platform.subscriptions.manage')->group(function () {
            Route::post('agencies/{agency}/subscription/renew', [PlatformSubscriptionController::class, 'renew']);
            Route::post('agencies/{agency}/subscription/cancel', [PlatformSubscriptionController::class, 'cancel']);
            Route::get('subscription-changes', [PlatformSubscriptionController::class, 'changes']);
            Route::post('subscription-changes/{change}/approve', [PlatformSubscriptionController::class, 'approve'])->whereNumber('change');
            Route::post('subscription-changes/{change}/reject', [PlatformSubscriptionController::class, 'reject'])->whereNumber('change');
            Route::get('subscription-rules', [PlatformSubscriptionController::class, 'rules']);
            Route::put('subscription-rules', [PlatformSubscriptionController::class, 'updateRules']);
        });

        Route::get('plans', [PlanController::class, 'index'])->middleware('platform.can:platform.plans.manage,platform.agencies.view');
        Route::post('plans', [PlanController::class, 'store'])->middleware('platform.can:platform.plans.manage');
        Route::put('plans/{plan}', [PlanController::class, 'update'])->middleware('platform.can:platform.plans.manage');

        Route::get('audit-logs', [AuditLogController::class, 'platform'])->middleware('platform.can:platform.audit.view');
        Route::get('system-status', [SystemStatusController::class, 'show'])->middleware(['platform.can:platform.system.view', 'throttle:30,1']);

        Route::middleware('platform.can:platform.settings.manage')->group(function () {
            Route::get('settings', [PlatformSettingsController::class, 'show']);
            Route::put('settings', [PlatformSettingsController::class, 'update']);
            Route::post('settings/branding', [PlatformSettingsController::class, 'uploadBranding'])->middleware('throttle:uploads');
            Route::get('payment-gateways', [PlatformSettingsController::class, 'gateways']);
        });
        Route::get('domains', [PlatformSettingsController::class, 'domains'])->middleware('platform.can:platform.agencies.view');
        Route::middleware('platform.can:platform.agencies.manage')->group(function () {
            Route::post('domains/{domain}/check', [PlatformSettingsController::class, 'checkDomain'])->whereNumber('domain')->middleware('throttle:30,1');
            Route::delete('domains/{domain}', [PlatformSettingsController::class, 'removeDomain'])->whereNumber('domain');
        });

        Route::middleware('platform.can:platform.users.manage')->group(function () {
            Route::get('users', [PlatformUserController::class, 'index']);
            Route::post('users', [PlatformUserController::class, 'store'])->middleware('throttle:20,1');
            Route::put('users/{user}', [PlatformUserController::class, 'update'])->whereNumber('user');
            Route::post('users/{user}/invitation', [PlatformUserController::class, 'resend'])->whereNumber('user')->middleware('throttle:10,1');
            Route::delete('users/{user}/two-factor', [PlatformUserController::class, 'resetTwoFactor'])->whereNumber('user');
        });

        Route::middleware('platform.can:platform.notifications.manage')->group(function () {
            Route::get('announcements', [AnnouncementController::class, 'index']);
            Route::post('announcements', [AnnouncementController::class, 'store']);
            Route::put('announcements/{announcement}', [AnnouncementController::class, 'update'])->whereNumber('announcement');
            Route::post('announcements/{announcement}/publish', [AnnouncementController::class, 'publish'])->whereNumber('announcement');
            Route::post('announcements/{announcement}/end', [AnnouncementController::class, 'end'])->whereNumber('announcement');
            Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->whereNumber('announcement');
        });

        Route::middleware('platform.can:platform.support.manage')->group(function () {
            Route::get('support-requests', [PlatformSupportController::class, 'index']);
            Route::get('support-requests/{reference}', [PlatformSupportController::class, 'show']);
            Route::post('support-requests/{reference}/messages', [PlatformSupportController::class, 'reply'])->middleware('throttle:30,1');
            Route::patch('support-requests/{reference}', [PlatformSupportController::class, 'update']);
        });
    });
});
