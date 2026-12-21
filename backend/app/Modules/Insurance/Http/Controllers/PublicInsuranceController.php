<?php

namespace App\Modules\Insurance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Insurance\Http\Resources\InsurancePlanResource;
use App\Modules\Insurance\Models\InsurancePlan;
use App\Modules\Insurance\Services\InsurancePlanService;
use App\Modules\Insurance\Support\InsuranceCatalog;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Published travel insurance plans of the agency resolved from the host. */
class PublicInsuranceController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencyServiceManager $services,
        private readonly InsurancePlanService $plans,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        $agency = $this->context->require();
        if (! $this->services->isEnabled($agency, 'travel_insurance')) {
            throw ApiException::notFound('Travel insurance is not offered on this website.');
        }
        $plans = InsurancePlan::query()->published()->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('name')->limit(100)->get();

        return InsurancePlanResource::collection($plans)->additional(['meta' => [
            'plan_types' => InsuranceCatalog::PLAN_TYPES,
            'regions' => InsuranceCatalog::REGIONS,
            'max_travellers' => InsuranceCatalog::MAX_TRAVELLERS,
            'disclaimer' => InsuranceCatalog::disclaimer($agency->name),
        ] + $this->plans->availability()]);
    }
}
