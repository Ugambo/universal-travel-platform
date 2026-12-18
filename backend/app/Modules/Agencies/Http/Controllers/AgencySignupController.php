<?php

namespace App\Modules\Agencies\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Agencies\Http\Requests\AgencyProfileRequest;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyRegistrationService;
use App\Modules\Identity\Services\SessionPayload;
use App\Modules\Platform\Models\PlatformSetting;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/**
 * Self-service agency registration on the central platform. New agencies start
 * "pending_verification" on the Free Trial: the owner can configure everything,
 * but the public website goes live only after platform verification.
 */
class AgencySignupController extends Controller
{
    public function __invoke(Request $request, TenantContext $context, AgencyRegistrationService $registration, SessionPayload $payload): JsonResponse
    {
        if ($context->has()) {
            throw ApiException::notFound();
        }
        if (! PlatformSetting::get('allow_agency_self_registration', true)) {
            throw ApiException::forbidden('Agency registration is currently closed.', 'registration_closed');
        }

        $data = $request->validate([
            'agency.name' => ['required', 'string', 'max:150'],
            'agency.slug' => ['required', 'string', 'max:63'],
            'agency.country_code' => ['required', 'string', 'size:2', 'alpha'],
            'agency.default_currency' => ['required', 'string', 'size:3', 'alpha'],
            'agency.timezone' => ['required', 'timezone:all'],
            'agency.email' => ['required', 'email', 'max:255'],
            'agency.phone' => ['nullable', 'string', 'max:50'],
            'owner.name' => ['required', 'string', 'max:255'],
            'owner.email' => ['required', 'email', 'max:255'],
            'owner.password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'accept_terms' => ['accepted'],
        ]);

        $email = strtolower($data['owner']['email']);
        if (User::query()->whereNull('agency_id')->where('email', $email)->exists()) {
            // Existing staff must sign in and be added by an owner / the platform, so a
            // stranger cannot attach agencies to someone else's account.
            throw ApiException::conflict('An account with this e-mail already exists. Sign in instead or use another e-mail.', 'email_taken');
        }

        $profile = collect($data['agency'])->only(array_keys(AgencyProfileRequest::profileRules(true)))->all();
        $profile['slug'] = $data['agency']['slug'];
        $profile['country_code'] = strtoupper($profile['country_code']);
        $profile['default_currency'] = strtoupper($profile['default_currency']);

        $agency = $registration->register($profile, $data['owner'], ['status' => Agency::STATUS_PENDING]);

        $owner = User::query()->whereNull('agency_id')->where('email', $email)->firstOrFail();
        Auth::guard('web')->login($owner);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json(['data' => array_merge($payload->for($owner), ['agency' => ['uuid' => $agency->uuid, 'slug' => $agency->slug, 'status' => $agency->status]])], 201);
    }
}
