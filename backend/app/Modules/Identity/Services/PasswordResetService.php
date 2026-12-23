<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Identity\Notifications\AccountInvitation;
use App\Modules\Identity\Notifications\ResetPassword;
use App\Modules\Platform\Support\PlatformSettings;
use App\Support\Mail\MailBrand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Password reset / set-password tokens keyed by user id (not e-mail), because the
 * same e-mail can exist as a staff account and as customer accounts of several
 * agencies. Tokens are stored hashed and expire.
 */
class PasswordResetService
{
    public function __construct(private readonly AgencyUrlService $urls) {}

    public function createToken(User $user): string
    {
        $token = Str::random(64);
        DB::table('user_password_resets')->upsert(
            [['user_id' => $user->getKey(), 'token_hash' => hash('sha256', $token), 'created_at' => now()]],
            ['user_id'],
            ['token_hash', 'created_at'],
        );

        return $token;
    }

    public function linkFor(User $user, ?Agency $agency, string $path = '/reset-password'): string
    {
        $token = $this->createToken($user);

        return $this->urls->frontendBase($agency).$path.'?'.http_build_query(['uid' => $user->getKey(), 'token' => $token]);
    }

    public function sendReset(User $user, ?Agency $agency): void
    {
        $user->notify(new ResetPassword($this->linkFor($user, $agency), $agency?->name ?? PlatformSettings::name(), MailBrand::for($agency)));
    }

    public function sendInvitation(User $user, Agency $agency): void
    {
        $user->notify(new AccountInvitation($this->linkFor($user, $agency, '/set-password'), $agency->name, MailBrand::forAgency($agency)));
    }

    /** Invitation to the platform console (central domain). */
    public function sendPlatformInvitation(User $user, string $platformName): void
    {
        $user->notify(new AccountInvitation($this->linkFor($user, null, '/set-password'), $platformName, new MailBrand($platformName, $this->urls->frontendBase())));
    }

    public function reset(int $userId, string $token, string $password): ?User
    {
        $row = DB::table('user_password_resets')->where('user_id', $userId)->first();
        $expired = $row && now()->subMinutes((int) config('platform.password_reset_expire_minutes', 60))->gt($row->created_at);

        if (! $row || $expired || ! hash_equals($row->token_hash, hash('sha256', $token))) {
            return null;
        }

        $user = User::query()->find($userId);
        if (! $user || ! $user->isActive()) {
            return null;
        }

        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->email_verified_at ??= now(); // possession of the mailed link proves the address
            $user->save();
            $user->tokens()->delete();
            DB::table('user_password_resets')->where('user_id', $user->getKey())->delete();
            DB::table('sessions')->where('user_id', $user->getKey())->delete();
        });

        return $user;
    }
}
