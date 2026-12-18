<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Http\Requests\PackageRequest;
use App\Modules\Catalogue\Http\Resources\PackageResource;
use App\Modules\Catalogue\Models\TourPackage;
use App\Modules\Catalogue\Services\CatalogueService;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PackageController extends Controller
{
    public function __construct(private readonly CatalogueService $catalogue) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = TourPackage::query()->with(['destination', 'category']);
        foreach (['status', 'service_key', 'travel_type', 'destination_id', 'category_id'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }

        return PackageResource::collection(ListQuery::paginate($query, $request,
            searchable: ['title', 'slug', 'departure_location'],
            sortable: ['title', 'price', 'created_at', 'updated_at', 'departure_date'],
            defaultSort: '-updated_at',
        ));
    }

    public function show(TourPackage $package): PackageResource
    {
        return new PackageResource($package->load(['destination', 'category', 'itinerary', 'prices']));
    }

    public function store(PackageRequest $request): JsonResponse
    {
        return (new PackageResource($this->catalogue->savePackage(null, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(PackageRequest $request, TourPackage $package): PackageResource
    {
        return new PackageResource($this->catalogue->savePackage($package, $request->validated()));
    }

    public function destroy(TourPackage $package): JsonResponse
    {
        $this->catalogue->deletePackage($package);

        return response()->json(['message' => 'Package deleted.']);
    }
}
