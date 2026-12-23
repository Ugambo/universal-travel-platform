<?php

namespace App\Modules\Customers\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Notifications\SignInEmailChanged;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Mail\MailBrand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff edits of a customer record. When the customer has an online account, a
 * new e-mail on the record also becomes the address they sign in with, so the
 * record and the login never drift apart.
 *
 * The new address must be confirmed from a link sent to it (until then the
 * customer's bookings stay hidden, as for any unconfirmed account), outstanding
 * password-reset links stop working, and the old address is told about the
 * change, so a mistaken or unwanted change is noticed.
 */
class CustomerAccountEmailService
{
    public function __construct(
        private readonly CustomerService $customers,
        private readonly EmailVerificationService $verification,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function update(Customer $customer, array $data): Customer
    {
        if ($customer->user_id === null || ! array_key_exists('email', $data)) {
            return $this->customers->update($customer, $data);
        }

        $email = $data['email'] === null ? null : Str::lower(trim((string) $data['email']));
        if ($email === null) {
            throw ValidationException::withMessages(['email' => 'This customer has an online account, so an e-mail address is required.']);
        }
        if ($email === Str::lower((string) $customer->email)) {
            return $this->customers->update($customer, $data);
        }

        $agency = $this->context->require();
        $change = DB::transaction(function () use ($customer, $data, $email, $agency) {
            $user = User::query()->whereKey($customer->user_id)->where('agency_id', $agency->getKey())->lockForUpdate()->first();
            if (! $user || Str::lower($user->email) === $email) {
                return [$this->customers->update($customer, $data), null, null];
            }

            // Customer logins are unique within the agency, deleted accounts included (users.agency_scope + email).
            $taken = User::withTrashed()->where('agency_id', $agency->getKey())->where('email', $email)->whereKeyNot($user->getKey())->exists();
            if ($taken) {
                throw ValidationException::withMessages(['email' => 'Another customer account on this website already uses this e-mail address.']);
            }

            $previous = $user->email;
            $updated = $this->customers->update($customer, $data);
            $user->forceFill(['email' => $email, 'email_verified_at' => null])->save();
            DB::table('user_password_resets')->where('user_id', $user->getKey())->delete();
            $this->audit->log('customer.sign_in_email_changed', $updated, ['email' => $previous], ['email' => $email], ['user_id' => $user->getKey()]);

            return [$updated, $user, $previous];
        });

        [$updated, $user, $previous] = $change;
        if ($user !== null) {
            $this->verification->send($user, $agency);
            Notification::route('mail', $previous)->notify(new SignInEmailChanged($agency->name, self::mask($user->email), $agency->email, MailBrand::forAgency($agency)));
        }

        return $updated;
    }

    /** a***a@example.com: enough for the owner to recognise, without spelling it out. */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $shown = mb_strlen($local) <= 2 ? mb_substr($local, 0, 1).'***' : mb_substr($local, 0, 1).'***'.mb_substr($local, -1);

        return $shown.'@'.$domain;
    }
}
