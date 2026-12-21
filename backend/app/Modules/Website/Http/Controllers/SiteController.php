<?php

namespace App\Modules\Website\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Agencies\Services\AgencySettingsService;
use App\Modules\Platform\Models\PlatformSetting;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * Bootstraps the SPA for the current host: either an agency's public profile
 * (branding, contact, enabled services) or the central platform. Exposes only
 * public settings groups.
 */
class SiteController extends Controller
{
    public function __invoke(TenantContext $context, AgencySettingsService $settings, AgencyServiceManager $services): JsonResponse
    {
        $agency = $context->agency();

        if ($agency === null) {
            return response()->json(['data' => [
                'kind' => 'platform',
                'platform' => [
                    'name' => PlatformSettings::name(),
                    'self_registration' => (bool) PlatformSetting::get('allow_agency_self_registration', true),
                    'installed' => PlatformSetting::get('installed_at') !== null,
                    'branding' => PlatformSettings::branding(),
                    'support' => ['email' => PlatformSettings::supportEmail(), 'phone' => PlatformSetting::get('support_phone')],
                    'defaults' => ['timezone' => PlatformSetting::get('default_timezone', config('app.timezone')), 'currency' => PlatformSetting::get('default_currency', 'USD')],
                ],
            ]]);
        }

        if (! $agency->isPubliclyVisible()) {
            return response()->json(['data' => [
                'kind' => 'agency_unavailable',
                'agency' => ['name' => $agency->name, 'status' => $agency->isSuspended() ? 'suspended' : 'pending'],
            ]], 503);
        }

        return response()->json(['data' => [
            'kind' => 'agency',
            'agency' => [
                'uuid' => $agency->uuid,
                'name' => $agency->name,
                'slug' => $agency->slug,
                'country_code' => $agency->country_code,
                'default_currency' => $agency->default_currency,
                'timezone' => $agency->timezone,
                'locale' => $agency->locale,
                'contact' => [
                    'email' => $agency->email,
                    'phone' => $agency->phone,
                    'whatsapp' => $agency->whatsapp,
                    'address' => array_values(array_filter([$agency->address_line1, $agency->address_line2, $agency->city, $agency->state, $agency->postal_code])),
                ],
            ],
            'settings' => $settings->all($agency, publicOnly: true),
            'services' => $services->list($agency, enabledOnly: true),
        ]]);
    }
}
