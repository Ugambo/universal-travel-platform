<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Services\SessionPayload;
use App\Modules\Identity\Services\TwoFactorService;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The second step of sign-in, and each person's own two-step settings.
 * Changing the settings asks for the current password again.
 */
class TwoFactorController extends Controller
{
    /** Session key holding a sign-in that passed the password check and waits for a code. */
    public const PENDING = 'auth.two_factor_pending';

    /** Minutes a pending sign-in stays valid. */
    public const PENDING_MINUTES = 10;

    /** Wrong codes allowed for one pending sign-in before the password is asked again. */
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly SessionPayload $payload,
        private readonly AuditLogger $audit,
    ) {}

    public function challenge(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'required_without:recovery_code', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'required_without:code', 'string', 'max:40'],
        ]);
        if (! $request->hasSession()) {
            throw new ApiException('Two-step sign-in needs a browser session.', 'session_required', 400);
        }

        $pending = $request->session()->get(self::PENDING);
        $user = is_array($pending) && ($pending['expires_at'] ?? 0) > now()->getTimestamp()
            ? User::query()->find($pending['user_id'] ?? 0)
            : null;
        if (! $user || ! $user->isActive() || ! $user->hasTwoFactorEnabled()) {
            $request->session()->forget(self::PENDING);
            throw new ApiException('Your sign-in has expired. Enter your e-mail and password again.', 'two_factor_expired', 409);
        }

        $usedRecovery = ! empty($data['recovery_code']);
        $ok = $usedRecovery
            ? $this->twoFactor->useRecoveryCode($user, (string) $data['recovery_code'])
            : $this->twoFactor->verifyCode($user, (string) $data['code']);

        if (! $ok) {
            $attempts = (int) ($pending['attempts'] ?? 0) + 1;
            $this->audit->log('auth.two_factor_failed', $user, context: ['attempt' => $attempts], agencyId: $user->agency_id, userId: $user->getKey());
            if ($attempts >= self::MAX_ATTEMPTS) {
                $request->session()->forget(self::PENDING);
                throw new ApiException('Too many wrong codes. Enter your e-mail and password again.', 'two_factor_expired', 409);
            }
            $request->session()->put(self::PENDING, array_merge($pending, ['attempts' => $attempts]));
            throw ValidationException::withMessages([$usedRecovery ? 'recovery_code' : 'code' => $usedRecovery
                ? 'That recovery code is not valid or was already used.'
                : 'That code is not right. Try the newest code from your app.']);
        }

        $request->session()->forget(self::PENDING);
        $user->refresh();
        Auth::guard('web')->login($user, (bool) ($pending['remember'] ?? false));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->log('auth.login', $user, context: ['portal' => $pending['portal'] ?? 'staff', 'two_factor' => $usedRecovery ? 'recovery_code' : 'app'], agencyId: $user->agency_id, userId: $user->getKey());

        $body = ['data' => $this->payload->for($user)];
        if ($usedRecovery) {
            $body['message'] = 'Signed in with a recovery code. '.$this->twoFactor->status($user)['recovery_codes_left'].' left.';
        }

        return response()->json($body);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->twoFactor->status($this->eligible($request))]);
    }

    public function enable(Request $request): JsonResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']]);

        return response()->json(['data' => $this->twoFactor->begin($this->eligible($request))]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->eligible($request);
        $codes = $this->twoFactor->confirm($user, $data['code']);

        return response()->json(['message' => 'Two-step sign-in is on.', 'data' => ['recovery_codes' => $codes, 'status' => $this->twoFactor->status($user)]]);
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']]);
        $user = $this->eligible($request);
        $codes = $this->twoFactor->regenerateRecoveryCodes($user);

        return response()->json(['message' => 'New recovery codes created. The old ones no longer work.', 'data' => ['recovery_codes' => $codes, 'status' => $this->twoFactor->status($user)]]);
    }

    public function disable(Request $request): JsonResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']]);
        $user = $this->eligible($request);
        $this->twoFactor->disable($user);

        return response()->json(['message' => 'Two-step sign-in is off.', 'data' => $this->twoFactor->status($user)]);
    }

    private function eligible(Request $request): User
    {
        $user = $request->user();
        if (! $this->twoFactor->supports($user)) {
            throw ApiException::forbidden('Two-step sign-in is available to staff and administrators.', 'two_factor_not_available');
        }

        return $user;
    }
}
