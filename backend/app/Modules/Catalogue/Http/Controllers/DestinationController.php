<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Http\Requests\DestinationRequest;
use App\Modules\Catalogue\Http\Resources\DestinationResource;
use App\Modules\Catalogue\Models\Destination;
use App\Modules\Catalogue\Services\CatalogueService;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Agency administration of destinations. Binding goes through the agency scope. */
class DestinationController extends Controller
{
    public function __construct(private readonly CatalogueService $catalogue) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Destination::query()->withCount('packages');
        foreach (['status', 'scope'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }

        return DestinationResource::collection(ListQuery::paginate($query, $request,
            searchable: ['name', 'city', 'country_code'],
            sortable: ['name', 'created_at', 'sort_order', 'updated_at'],
            defaultSort: 'sort_order',
        ));
    }

    /** Lightweight list for pickers (package editor, booking form). */
    public function options(): JsonResponse
    {
        return response()->json(['data' => Destination::query()->orderBy('name')->get(['id', 'name', 'slug', 'country_code', 'status'])]);
    }

    public function show(Destination $destination): DestinationResource
    {
        return new DestinationResource($destination->loadCount('packages'));
    }

    public function store(DestinationRequest $request): JsonResponse
    {
        return (new DestinationResource($this->catalogue->saveDestination(null, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(DestinationRequest $request, Destination $destination): DestinationResource
    {
        return new DestinationResource($this->catalogue->saveDestination($destination, $request->validated()));
    }

    public function destroy(Destination $destination): JsonResponse
    {
        $this->catalogue->deleteDestination($destination);

        return response()->json(['message' => 'Destination deleted.']);
    }
}
