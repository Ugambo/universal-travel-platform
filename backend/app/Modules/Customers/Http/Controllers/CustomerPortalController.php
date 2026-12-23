<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Http\Resources\CustomerResource;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The signed-in customer's own CRM record. Only ever their own row. */
class CustomerPortalController extends Controller
{
    public function __construct(private readonly CustomerService $customers) {}

    public function show(Request $request): CustomerResource
    {
        return (new CustomerResource($this->own($request)->load('documents')))->withSensitive();
    }

    public function update(Request $request): CustomerResource
    {
        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'city' => ['nullable', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'nationality' => ['nullable', 'string', 'size:2', 'alpha'],
            'passport_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
            'passport_expiry' => ['nullable', 'date'],
            'nin' => ['nullable', 'string', 'regex:/^\d{11}$/'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
            'text_updates' => ['sometimes', 'boolean'],
            'locale' => ['sometimes', 'nullable', Rule::in(Locales::offered(app(TenantContext::class)->require()))],
        ], ['nin.regex' => 'A NIN is 11 digits.']);
        $own = $this->own($request);
        $consentBefore = (bool) $own->text_updates;
        $customer = $this->customers->update($own, $data);
        if (array_key_exists('text_updates', $data) && (bool) $data['text_updates'] !== $consentBefore) {
            app(AuditLogger::class)->log('customer.text_updates_'.($data['text_updates'] ? 'enabled' : 'disabled'), $customer, ['text_updates' => $consentBefore], ['text_updates' => (bool) $data['text_updates']]);
        }
        if (isset($data['first_name']) || isset($data['last_name'])) {
            $request->user()->forceFill(['name' => $customer->full_name])->save();
        }

        return (new CustomerResource($customer->load('documents')))->withSensitive();
    }

    public function own(Request $request): Customer
    {
        $user = $request->user();
        $customer = Customer::query()->where('user_id', $user->getKey())->first();
        if ($customer) {
            return $customer;
        }
        if ($user->email_verified_at === null && Customer::withTrashed()->where('email', strtolower($user->email))->exists()) {
            throw ApiException::forbidden('Confirm your e-mail address to open your customer record.', 'email_verification_required');
        }
        throw ApiException::notFound('Customer profile not found.');
    }
}
