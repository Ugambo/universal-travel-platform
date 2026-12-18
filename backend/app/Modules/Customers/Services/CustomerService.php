<?php

namespace App\Modules\Customers\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    /** Creates a customer portal login for the agency, linking an existing CRM record with the same e-mail. */
    public function registerPortalAccount(Agency $agency, array $data): User
    {
        $email = Str::lower(trim($data['email']));

        return $this->context->runAs($agency, fn () => DB::transaction(function () use ($agency, $data, $email) {
            $taken = User::query()->where('agency_id', $agency->getKey())->where('email', $email)->lockForUpdate()->exists();
            if ($taken) {
                throw ValidationException::withMessages(['email' => 'An account with this e-mail already exists. Try signing in or resetting your password.']);
            }

            $user = new User([
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
            ]);
            $user->agency_id = $agency->getKey();
            $user->type = User::TYPE_CUSTOMER;
            $user->status = User::STATUS_ACTIVE;
            $user->save();

            $customer = Customer::query()->where('email', $email)->whereNull('user_id')->first();
            if ($customer) {
                $customer->forceFill(['user_id' => $user->getKey()])->save();
            } else {
                $this->create([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'email' => $email,
                    'phone' => $data['phone'] ?? null,
                    'marketing_opt_in' => (bool) ($data['marketing_opt_in'] ?? false),
                    'source' => 'website',
                ], $user);
            }
            $this->audit->log('customer.registered', $user, agencyId: $agency->getKey(), userId: $user->getKey());

            return $user;
        }));
    }

    /** Must be called inside an agency context. */
    public function create(array $data, ?User $portalUser = null): Customer
    {
        $customer = new Customer($data);
        $customer->email = isset($data['email']) ? Str::lower($data['email']) : null;
        $customer->user_id = $portalUser?->getKey();
        $customer->reference = $this->nextReference();
        $customer->save();
        $this->audit->log('customer.created', $customer, [], $customer->only(['reference', 'first_name', 'last_name', 'email']));

        return $customer;
    }

    public function update(Customer $customer, array $data): Customer
    {
        if (array_key_exists('email', $data) && $data['email'] !== null) {
            $data['email'] = Str::lower($data['email']);
        }
        $customer->fill($data)->save();
        $this->audit->logChanges('customer.updated', $customer);

        return $customer;
    }

    public function delete(Customer $customer): void
    {
        $customer->delete();
        $this->audit->log('customer.deleted', $customer, ['reference' => $customer->reference]);
    }

    private function nextReference(): string
    {
        do {
            $ref = 'CUS-'.strtoupper(Str::random(8));
        } while (Customer::withTrashed()->where('reference', $ref)->exists());

        return $ref;
    }
}
