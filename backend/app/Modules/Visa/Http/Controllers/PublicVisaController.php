<?php

namespace App\Modules\Visa\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Visa\Http\Resources\VisaServiceResource;
use App\Modules\Visa\Models\VisaService;
use App\Modules\Visa\Services\VisaServiceManager;
use App\Modules\Visa\Support\VisaCatalog;
use App\Support\Http\ApiException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Published visa services of the agency resolved from the host. */
class PublicVisaController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencyServiceManager $services,
        private readonly VisaServiceManager $manager,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->ensureEnabled();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'category' => ['nullable', Rule::in(array_keys(VisaCatalog::CATEGORIES))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);
        $countries = VisaService::query()->published()->distinct()->orderBy('country_code')->pluck('country_code');

        return VisaServiceResource::collection($this->manager->search($filters)->paginate((int) ($filters['per_page'] ?? 24))->withQueryString())
            ->additional(['meta' => [
                'categories' => VisaCatalog::CATEGORIES,
                'countries' => $countries,
                'disclaimer' => VisaCatalog::DISCLAIMER,
            ]]);
    }

    public function show(string $slug): VisaServiceResource
    {
        $this->ensureEnabled();
        $service = VisaService::query()->published()->where('slug', $slug)->first()
            ?? throw ApiException::notFound('Visa service not found.');

        return new VisaServiceResource($service);
    }

    private function ensureEnabled(): void
    {
        if (! $this->services->isEnabled($this->context->require(), 'visa_assistance')) {
            throw ApiException::notFound('Visa assistance is not offered on this website.');
        }
    }
}
