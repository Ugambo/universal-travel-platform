<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step sign-in with an authenticator app (TOTP, RFC 6238: 6 digits, 30 seconds).
 *
 * The secret is stored encrypted and only becomes active once the user proves the app
 * works by entering a code. Each accepted code moves `two_factor_last_step` forward,
 * so a code cannot be replayed. Recovery codes are random, shown once, stored as
 * SHA-256 hashes and consumed on use.
 */
class TwoFactorService
{
    public const RECOVERY_CODES = 8;

    /** Codes from one step before or after now are accepted, for clocks that drift. */
    private const WINDOW = 1;

    public function __construct(
        private readonly Google2FA $totp,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /** Only staff and platform administrators use two-step sign-in. */
    public function supports(User $user): bool
    {
        return $user->isStaff() || $user->isPlatformUser();
    }

    /**
     * Starts (or restarts) setup with a fresh secret. Nothing changes at sign-in until confirm().
     *
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function begin(User $user): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw new ApiException('Two-step sign-in is already on. Turn it off first to set up a new app.', 'two_factor_already_enabled', 409);
        }

        $secret = $this->totp->generateSecretKey(32);
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        $url = $this->totp->getQRCodeUrl($this->issuer(), $user->email, $secret);

        return ['secret' => $secret, 'otpauth_url' => $url, 'qr_svg' => $this->qr($url)];
    }

    /** @return list<string> the recovery codes, in plain text: this is the only time they are shown */
    public function confirm(User $user, string $code): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw new ApiException('Two-step sign-in is already on.', 'two_factor_already_enabled', 409);
        }
        if ($user->two_factor_secret === null) {
            throw new ApiException('Start the setup first.', 'two_factor_not_started', 409);
        }

        return DB::transaction(function () use ($user, $code) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $step = $this->acceptCode($locked, $code);
            if ($step === null) {
                throw new ApiException('That code is not right. Check the time on your phone and try the newest code.', 'invalid_two_factor_code', 422);
            }
            [$plain, $hashes] = $this->newRecoveryCodes();
            $locked->forceFill([
                'two_factor_confirmed_at' => now(),
                'two_factor_last_step' => $step,
                'two_factor_recovery_codes' => $hashes,
            ])->save();
            $user->setRawAttributes($locked->getAttributes(), true);
            $this->audit->log('auth.two_factor_enabled', $user, agencyId: $this->context->id(), userId: $user->getKey());

            return $plain;
        });
    }

    /** Checks a sign-in code (from the app) and records its step so it cannot be used again. */
    public function verifyCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $step = $locked->hasTwoFactorEnabled() ? $this->acceptCode($locked, $code) : null;
            if ($step === null) {
                return false;
            }
            $locked->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        });
    }

    /** Uses up one recovery code. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', self::normalizeRecoveryCode($code));

        return DB::transaction(function () use ($user, $hash) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $codes = $locked->hasTwoFactorEnabled() ? (array) $locked->two_factor_recovery_codes : [];
            foreach ($codes as $i => $stored) {
                if (is_string($stored) && hash_equals($stored, $hash)) {
                    unset($codes[$i]);
                    $locked->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                    return true;
                }
            }

            return false;
        });
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw new ApiException('Two-step sign-in is off.', 'two_factor_not_enabled', 409);
        }
        [$plain, $hashes] = $this->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $hashes])->save();
        $this->audit->log('auth.two_factor_recovery_codes_regenerated', $user, agencyId: $this->context->id(), userId: $user->getKey());

        return $plain;
    }

    /** Turns two-step sign-in off. $by is someone else when an administrator resets it. */
    public function disable(User $user, ?User $by = null, ?string $reason = null): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        // Someone else turned it off: an administrator, or the server command line (no $by, with a reason).
        $resetByOther = $by !== null ? ! $by->is($user) : $reason !== null;
        $this->audit->log(
            $resetByOther ? 'auth.two_factor_reset' : 'auth.two_factor_disabled',
            $user,
            context: array_filter(['by' => $resetByOther ? ($by->email ?? 'server') : null, 'reason' => $reason]),
            agencyId: $this->context->id(),
            userId: $by?->getKey() ?? $user->getKey(),
        );
    }

    /** @return array{enabled: bool, pending_setup: bool, recovery_codes_left: int, confirmed_at: ?string} */
    public function status(User $user): array
    {
        return [
            'enabled' => $user->hasTwoFactorEnabled(),
            'pending_setup' => ! $user->hasTwoFactorEnabled() && $user->two_factor_secret !== null,
            'recovery_codes_left' => $user->hasTwoFactorEnabled() ? count((array) $user->two_factor_recovery_codes) : 0,
            'confirmed_at' => $user->two_factor_confirmed_at?->toIso8601String(),
        ];
    }

    public static function normalizeRecoveryCode(string $code): string
    {
        return Str::lower((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /** The accepted time step, or null. Steps at or before the last accepted one are refused. */
    private function acceptCode(User $user, string $code): ?int
    {
        $code = (string) preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code) || $user->two_factor_secret === null) {
            return null;
        }
        $step = $this->totp->verifyKeyNewer($user->two_factor_secret, $code, $user->two_factor_last_step ?? 0, self::WINDOW);

        return is_int($step) ? $step : null;
    }

    /** @return array{0: list<string>, 1: list<string>} plain codes and their hashes */
    private function newRecoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $raw = Str::lower(Str::random(10)); // letters and digits: about 51 bits per code
            $plain[] = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
        }

        return [$plain, array_map(fn ($c) => hash('sha256', self::normalizeRecoveryCode($c)), $plain)];
    }

    /** The name shown in the authenticator app: the agency on its own site, otherwise the platform. */
    private function issuer(): string
    {
        $name = $this->context->agency()->name ?? PlatformSettings::name();

        return trim(str_replace(':', ' ', $name)) ?: 'Travel platform';
    }

    private function qr(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);

        return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }
}
