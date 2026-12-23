<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Http\Requests\CustomerRequest;
use App\Modules\Customers\Http\Resources\CustomerResource;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerAccountEmailService;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Route model binding for {customer} goes through Customer's agency scope, so an
 * id belonging to another agency is a 404, never a leak.
 */
class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $customers,
        private readonly CustomerAccountEmailService $accountEmail,
        private readonly AccessControl $access,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Customer::query()->with(['user:id,avatar_path', 'documents']);
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return CustomerResource::collection(ListQuery::paginate($query, $request,
            searchable: ['first_name', 'last_name', 'email', 'phone', 'reference'],
            sortable: ['created_at', 'last_name', 'first_name', 'reference'],
        ));
    }

    public function store(CustomerRequest $request): JsonResponse
    {
        $customer = $this->customers->create($request->validated());

        return $this->present($request, $customer)->response()->setStatusCode(201);
    }

    public function show(Request $request, Customer $customer): CustomerResource
    {
        return $this->present($request, $customer);
    }

    public function update(CustomerRequest $request, Customer $customer): CustomerResource
    {
        // A new e-mail on a customer with an online account also moves their sign-in address.
        return $this->present($request, $this->accountEmail->update($customer, $request->validated()));
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $this->customers->delete($customer);

        return response()->json(['message' => 'Customer deleted.']);
    }

    private function present(Request $request, Customer $customer): CustomerResource
    {
        return (new CustomerResource($customer->loadMissing(['user:id,avatar_path', 'documents'])))->withSensitive(
            $this->access->agencyCan($request->user(), $this->context->require(), 'customers.view_sensitive')
        );
    }
}
