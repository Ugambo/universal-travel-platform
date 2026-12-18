<?php

namespace App\Modules\Agencies\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Http\Resources\DomainResource;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Services\DomainService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AgencyDomainController extends Controller
{
    public function __construct(private readonly DomainService $domains, private readonly TenantContext $context) {}

    public function index(): AnonymousResourceCollection
    {
        return DomainResource::collection(AgencyDomain::query()->orderByDesc('is_primary')->orderBy('domain')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:253']]);

        return (new DomainResource($this->domains->addCustomDomain($this->context->require(), $data['domain'])))->response()->setStatusCode(201);
    }

    public function verify(AgencyDomain $domain): DomainResource
    {
        return new DomainResource($this->domains->verify($domain));
    }

    public function makePrimary(AgencyDomain $domain): DomainResource
    {
        return new DomainResource($this->domains->makePrimary($domain));
    }

    public function destroy(AgencyDomain $domain): JsonResponse
    {
        $this->domains->remove($domain);

        return response()->json(['message' => 'Domain removed.']);
    }
}
