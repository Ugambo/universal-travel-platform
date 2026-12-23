<?php

namespace App\Modules\Agencies\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Http\Requests\AgencyProfileRequest;
use App\Modules\Agencies\Http\Resources\AgencyResource;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Agencies\Services\AgencySettingsService;
use App\Modules\Agencies\Support\AgencySettingsSchema;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Media\Services\MediaService;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The current agency's own configuration (profile, settings, branding, services). */
class AgencyAdminController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencySettingsService $settings,
        private readonly AgencyServiceManager $services,
        private readonly SubscriptionService $subscriptions,
        private readonly AccessControl $access,
        private readonly AuditLogger $audit,
    ) {}

    public function context(Request $request): JsonResponse
    {
        $agency = $this->context->require()->load('primaryDomain');
        /** @var AgencyMembership $membership */
        $membership = $request->attributes->get('agency_membership');

        return response()->json(['data' => [
            'agency' => (new AgencyResource($agency))->resolve(),
            'role' => ['key' => $membership->role->key, 'name' => $membership->role->name],
            'permissions' => $this->access->agencyPermissions($request->user(), $agency),
            'subscription' => $this->subscriptions->summary($agency),
            'services' => $this->services->list($agency),
            'settings' => $this->settings->all($agency),
        ]]);
    }

    public function updateProfile(AgencyProfileRequest $request): AgencyResource
    {
        $agency = $this->context->require();
        $agency->fill($request->profile())->save();
        $this->audit->logChanges('agency.profile.updated', $agency);

        return new AgencyResource($agency->load('primaryDomain'));
    }

    public function updateSecurity(Request $request): JsonResponse
    {
        $data = $request->validate(['require_two_factor' => ['required', 'boolean']]);
        $agency = $this->context->require();
        if ($data['require_two_factor'] && ! $request->user()->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['require_two_factor' => 'Turn on two-step sign-in for your own account first (My account).']);
        }
        $agency->forceFill(['require_two_factor' => $data['require_two_factor']])->save();
        $this->audit->logChanges('agency.security.updated', $agency);

        return response()->json(['message' => 'Saved.', 'data' => ['require_two_factor' => $agency->require_two_factor]]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => $this->settings->all($this->context->require())]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $agency = $this->context->require();
        $data = $request->validate(AgencySettingsSchema::rules());

        // Appearance managers may only touch branding; content managers website/seo/social.
        $groupPermissions = [
            'branding' => 'appearance.manage', 'website' => 'content.manage', 'seo' => 'content.manage',
            'social' => 'content.manage', 'localization' => 'settings.manage', 'compliance' => 'settings.manage', 'payments' => 'payment_gateways.manage',
        ];
        foreach (array_keys($data) as $group) {
            $needed = $groupPermissions[$group];
            if (! $this->access->agencyCan($request->user(), $agency, $needed) && ! $this->access->agencyCan($request->user(), $agency, 'settings.manage')) {
                throw ApiException::forbidden("You do not have permission to change {$group} settings.", 'permission_denied');
            }
        }

        return response()->json(['data' => $this->settings->update($agency, $data)]);
    }

    /** Upload a branding asset and store its URL in the branding/website/seo settings. */
    public function uploadBranding(Request $request, MediaService $media): JsonResponse
    {
        $slots = ['logo' => ['branding', 'logo_url'], 'logo_dark' => ['branding', 'logo_dark_url'], 'favicon' => ['branding', 'favicon_url'], 'hero' => ['website', 'hero_image_url'], 'og_image' => ['seo', 'og_image_url']];
        $data = $request->validate([
            'slot' => ['required', 'in:'.implode(',', array_keys($slots))],
            'file' => ['required', 'file', 'max:'.config('platform.uploads.image_max_kb'), 'mimes:'.implode(',', config('platform.uploads.image_mimes'))],
        ]);
        $agency = $this->context->require();
        $item = $media->store($data['file'], $agency, 'branding', $request->user());
        [$group, $key] = $slots[$data['slot']];
        $settings = $this->settings->update($agency, [$group => [$key => $item->url]]);

        return response()->json(['data' => ['url' => $item->url, 'settings' => $settings]], 201);
    }

    public function services(): JsonResponse
    {
        return response()->json(['data' => $this->services->list($this->context->require())]);
    }

    public function updateService(Request $request, string $service): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'booking_mode' => ['sometimes', 'in:enquiry,instant'],
            'display_name' => ['nullable', 'string', 'max:120'],
        ]);
        $agency = $this->context->require();
        $this->services->update($agency, $service, $data);

        return response()->json(['data' => $this->services->list($agency)]);
    }
}
