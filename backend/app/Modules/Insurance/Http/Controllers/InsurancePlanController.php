<?php

namespace App\Modules\Insurance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Insurance\Http\Requests\InsurancePlanRequest;
use App\Modules\Insurance\Http\Resources\InsurancePlanResource;
use App\Modules\Insurance\Models\InsurancePlan;
use App\Modules\Insurance\Services\InsurancePlanService;
use App\Modules\Insurance\Support\InsuranceCatalog;
use App\Modules\Tenancy\TenantContext;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Staff management of the agency's travel insurance plans. */
class InsurancePlanController extends Controller
{
    public function __construct(private readonly InsurancePlanService $plans, private readonly TenantContext $context) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = InsurancePlan::query();
        foreach (['status', 'plan_type'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }

        return InsurancePlanResource::collection(ListQuery::paginate($query, $request,
            searchable: ['name', 'slug', 'insurer_name'],
            sortable: ['name', 'insurer_name', 'created_at', 'updated_at', 'sort_order'],
            defaultSort: '-updated_at',
        ));
    }

    public function show(InsurancePlan $insurancePlan): InsurancePlanResource
    {
        return new InsurancePlanResource($insurancePlan);
    }

    public function store(InsurancePlanRequest $request): JsonResponse
    {
        return (new InsurancePlanResource($this->plans->save(null, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(InsurancePlanRequest $request, InsurancePlan $insurancePlan): InsurancePlanResource
    {
        return new InsurancePlanResource($this->plans->save($insurancePlan, $request->validated()));
    }

    public function destroy(InsurancePlan $insurancePlan): JsonResponse
    {
        $this->plans->delete($insurancePlan);

        return response()->json(['message' => 'Plan deleted.']);
    }

    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'plan_types' => InsuranceCatalog::PLAN_TYPES,
            'regions' => InsuranceCatalog::REGIONS,
            'price_basis' => InsuranceCatalog::PRICE_BASIS,
            'disclaimer' => InsuranceCatalog::disclaimer($this->context->require()->name),
        ] + $this->plans->availability()]);
    }
}
