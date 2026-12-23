<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Http\Resources\SavedTravellerResource;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\Traveller;
use App\Modules\Customers\Services\SavedTravellerService;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** The signed-in customer's saved travellers, and a read-only view for staff. */
class SavedTravellerController extends Controller
{
    public function __construct(private readonly SavedTravellerService $travellers, private readonly CustomerPortalController $portal) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SavedTravellerResource::collection($this->travellers->list($this->portal->own($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $traveller = $this->travellers->create($this->portal->own($request), $this->validated($request, true));

        return (new SavedTravellerResource($traveller))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $traveller): SavedTravellerResource
    {
        $model = $this->find($request, $traveller);
        $data = $this->validated($request, false);
        if ($request->boolean('clear_passport')) {
            $data['passport_number'] = null;
            $data['passport_expiry'] = null;
        }

        return new SavedTravellerResource($this->travellers->update($model, $data));
    }

    public function destroy(Request $request, int $traveller): JsonResponse
    {
        $this->travellers->delete($this->find($request, $traveller));

        return response()->json(['message' => 'Traveller removed.']);
    }

    /** Staff: the saved travellers of one customer (passports masked unless allowed). */
    public function forCustomer(Request $request, Customer $customer, AccessControl $access, TenantContext $context): AnonymousResourceCollection
    {
        $sensitive = $access->agencyCan($request->user(), $context->require(), 'customers.view_sensitive');

        return SavedTravellerResource::collection($this->travellers->list($customer)->map(fn ($t) => (new SavedTravellerResource($t))->sensitive($sensitive)));
    }

    private function find(Request $request, int $id): Traveller
    {
        return Traveller::query()->where('customer_id', $this->portal->own($request)->getKey())->whereKey($id)->first()
            ?? throw ApiException::notFound('Traveller not found.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';
        $data = $request->validate([
            'title' => ['nullable', 'in:Mr,Mrs,Ms,Miss,Mstr,Dr,Prof,Alhaji,Hajia'],
            'first_name' => [$required, 'string', 'max:100'],
            'last_name' => [$required, 'string', 'max:100'],
            'relationship' => ['nullable', 'string', 'max:50'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:female,male,other,unspecified'],
            'nationality' => ['nullable', 'string', 'size:2', 'alpha'],
            // Left out (or empty) on update: the stored passport number is kept.
            'passport_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
            'passport_expiry' => ['nullable', 'date'],
            'clear_passport' => ['sometimes', 'boolean'],
        ]);
        unset($data['clear_passport']);
        if (! $creating && ($data['passport_number'] ?? null) === null) {
            unset($data['passport_number']);
        }
        foreach (['nationality', 'passport_number'] as $upper) {
            if (isset($data[$upper])) {
                $data[$upper] = strtoupper($data[$upper]);
            }
        }

        return $data;
    }
}
