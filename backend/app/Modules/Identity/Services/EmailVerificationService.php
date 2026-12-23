<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Identity\Notifications\VerifyCustomerEmail;
use App\Support\Mail\MailBrand;

/**
 * Proof that a customer controls their e-mail address. Until it is verified the
 * account is never linked to an existing CRM record and cannot see bookings, so
 * registering with someone else's address reveals nothing.
 *
 * Tokens are stateless: an HMAC (app key) over user, agency, address and expiry.
 * Changing the address invalidates outstanding links.
 */
class EmailVerificationService
{
    private const TTL_HOURS = 48;

    public function __construct(
        private readonly AgencyUrlService $urls,
        private readonly CustomerService $customers,
        private readonly AuditLogger $audit,
    ) {}

    public function send(User $user, Agency $agency): void
    {
        if ($user->email_verified_at !== null) {
            return;
        }
        $url = $this->urls->frontendBase($agency).'/verify-email?token='.urlencode($this->token($user));
        $user->notify(new VerifyCustomerEmail($url, $agency->name, MailBrand::forAgency($agency)));
    }

    public function token(User $user, ?int $expires = null): string
    {
        $expires ??= now()->addHours(self::TTL_HOURS)->getTimestamp();

        return $user->getKey().'.'.$expires.'.'.$this->signature($user, $expires);
    }

    /** Returns the verified user, or null for an invalid, expired or foreign token. */
    public function verify(string $token, Agency $agency): ?User
    {
        if (! preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{64})$/', $token, $m)) {
            return null;
        }
        [, $id, $expires, $signature] = $m;
        if ((int) $expires < now()->getTimestamp()) {
            return null;
        }
        $user = User::query()->whereKey((int) $id)->where('agency_id', $agency->getKey())->where('type', User::TYPE_CUSTOMER)->first();
        if (! $user || ! hash_equals($this->signature($user, (int) $expires), $signature)) {
            return null;
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->audit->log('customer.email_verified', $user, agencyId: $agency->getKey(), userId: $user->getKey());
        }
        $this->customers->linkVerifiedAccount($agency, $user);

        return $user;
    }

    private function signature(User $user, int $expires): string
    {
        $payload = implode('|', ['verify-email', $user->getKey(), $user->agency_id, strtolower($user->email), $expires]);

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }
}
