<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Identity\Http\Requests\CustomerRegisterRequest;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Identity\Services\PasswordResetService;
use App\Modules\Identity\Services\SessionPayload;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SessionPayload $payload,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Staff log in globally (agency access is checked per request by membership).
     * Customers log in on an agency website and are scoped to that agency.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $this->findAccount($data['portal'], Str::lower($data['email']));

        // Always run a hash check so response timing does not reveal whether the account exists.
        $valid = Hash::check($data['password'], $user->password ?? self::dummyHash());
        if (! $user || ! $valid) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }
        if (! $user->isActive()) {
            throw ApiException::forbidden('This account is suspended.', 'account_suspended');
        }

        if ($user->hasTwoFactorEnabled() && ! $user->isCustomer()) {
            // Password is right; the session is not signed in until a code from the app is given.
            if (! $request->hasSession()) {
                throw new ApiException('Two-step sign-in needs a browser session.', 'session_required', 400);
            }
            $request->session()->regenerate();
            $request->session()->put(TwoFactorController::PENDING, [
                'user_id' => $user->getKey(),
                'remember' => (bool) ($data['remember'] ?? false),
                'portal' => $data['portal'],
                'expires_at' => now()->addMinutes(TwoFactorController::PENDING_MINUTES)->getTimestamp(),
                'attempts' => 0,
            ]);

            return response()->json(['data' => ['two_factor_required' => true]]);
        }

        Auth::guard('web')->login($user, (bool) ($data['remember'] ?? false));
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->log('auth.login', $user, context: ['portal' => $data['portal']], agencyId: $user->agency_id, userId: $user->getKey());

        return response()->json(['data' => $this->payload->for($user)]);
    }

    public function register(CustomerRegisterRequest $request, CustomerService $customers, EmailVerificationService $verification): JsonResponse
    {
        $agency = $this->context->require();
        $user = $customers->registerPortalAccount($agency, $request->validated());
        $verification->send($user, $agency);

        Auth::guard('web')->login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json(['data' => $this->payload->for($user)], 201);
    }

    public function verifyEmail(Request $request, EmailVerificationService $verification): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:200']]);
        $user = $verification->verify($data['token'], $this->context->require())
            ?? throw new ApiException('This confirmation link is invalid or has expired. Sign in and request a new one.', 'invalid_verification_token');

        return response()->json(['message' => 'E-mail address confirmed.', 'data' => ['email' => $user->email]]);
    }

    public function resendVerification(Request $request, EmailVerificationService $verification): JsonResponse
    {
        $verification->send($request->user(), $this->context->require());

        return response()->json(['message' => 'If your address still needs confirming, a new link is on its way.']);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->forget(TwoFactorController::PENDING);
        }
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Signed out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload->for($request->user())]);
    }

    public function forgotPassword(Request $request, PasswordResetService $passwords): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'portal' => ['required', 'in:staff,customer'],
        ]);

        $user = $this->findAccount($data['portal'], Str::lower($data['email']));
        if ($user?->isActive()) {
            // Links point at the agency's verified primary domain (or the central app), never the Host header.
            $passwords->sendReset($user, $this->context->agency());
        }

        // Identical response whether or not the account exists.
        return response()->json(['message' => 'If an account exists for that e-mail, a reset link has been sent.']);
    }

    public function resetPassword(Request $request, PasswordResetService $passwords, CustomerService $customers): JsonResponse
    {
        $data = $request->validate([
            'uid' => ['required', 'integer'],
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        $user = $passwords->reset((int) $data['uid'], $data['token'], $data['password']);
        if (! $user) {
            throw ValidationException::withMessages(['token' => 'This reset link is invalid or has expired.']);
        }
        $this->audit->log('auth.password_reset', $user, agencyId: $user->agency_id, userId: $user->getKey());
        if ($user->isCustomer() && $user->customerAgency) {
            // The reset link proved the address: link any CRM record waiting for it.
            $customers->linkVerifiedAccount($user->customerAgency, $user);
        }

        return response()->json(['message' => 'Your password has been updated. You can now sign in.']);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        // Customers keep their date of birth and NIN on their customer record (PUT /customer/profile).
        $personal = $user->isCustomer() ? ['prohibited'] : [];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'date_of_birth' => [...$personal, 'nullable', 'date', 'before:today', 'after:1900-01-01'],
            'nin' => [...$personal, 'nullable', 'string', 'regex:/^\d{11}$/'],
        ], ['nin.regex' => 'A NIN is 11 digits.']);
        $ninChanged = array_key_exists('nin', $data) && $data['nin'] !== $user->nin;
        $user->fill($data)->save();
        if ($ninChanged) {
            $this->audit->log('profile.nin_'.($data['nin'] === null ? 'removed' : 'changed'), $user, agencyId: $user->agency_id, userId: $user->getKey());
        }

        return response()->json(['data' => $this->payload->for($user)]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()],
        ]);
        $user = $request->user();
        $user->forceFill(['password' => $data['password']])->save();
        $this->audit->log('auth.password_changed', $user, agencyId: $user->agency_id, userId: $user->getKey());

        return response()->json(['message' => 'Password updated.']);
    }

    private static ?string $dummyHash = null;

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make(Str::random(32));
    }

    private function findAccount(string $portal, string $email): ?User
    {
        if ($portal === 'customer') {
            $agencyId = $this->context->id();
            if ($agencyId === null) {
                throw new ApiException('Customer sign-in is only available on an agency website.', 'tenant_required', 404);
            }

            return User::query()->where('agency_id', $agencyId)->where('type', User::TYPE_CUSTOMER)->where('email', $email)->first();
        }

        return User::query()->whereNull('agency_id')->whereIn('type', [User::TYPE_STAFF, User::TYPE_PLATFORM])->where('email', $email)->first();
    }
}
