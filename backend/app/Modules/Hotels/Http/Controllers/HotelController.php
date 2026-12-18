<?php

namespace App\Modules\Hotels\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hotels\Http\Requests\HotelRequest;
use App\Modules\Hotels\Http\Resources\HotelResource;
use App\Modules\Hotels\Models\Hotel;
use App\Modules\Hotels\Services\HotelService;
use App\Modules\Hotels\Support\HotelCatalog;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Staff management of the agency's hotel listings. */
class HotelController extends Controller
{
    public function __construct(private readonly HotelService $hotels) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Hotel::query()->with('destination')->withCount('rooms');
        foreach (['status', 'destination_id', 'country_code', 'property_type'] as $filter) {
            if ($value = $request->query($filter)) {
                $query->where($filter, $value);
            }
        }

        return HotelResource::collection(ListQuery::paginate($query, $request,
            searchable: ['name', 'slug', 'city'],
            sortable: ['name', 'city', 'star_rating', 'created_at', 'updated_at', 'sort_order'],
            defaultSort: '-updated_at',
        ));
    }

    public function show(Hotel $hotel): HotelResource
    {
        return new HotelResource($hotel->load(['destination', 'rooms']));
    }

    public function store(HotelRequest $request): JsonResponse
    {
        return (new HotelResource($this->hotels->save(null, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(HotelRequest $request, Hotel $hotel): HotelResource
    {
        return new HotelResource($this->hotels->save($hotel, $request->validated()));
    }

    public function destroy(Hotel $hotel): JsonResponse
    {
        $this->hotels->delete($hotel);

        return response()->json(['message' => 'Hotel deleted.']);
    }

    /** Vocabularies for the editor and the public filters. */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'property_types' => HotelCatalog::PROPERTY_TYPES,
            'board_basis' => HotelCatalog::BOARD_BASIS,
            'availability' => HotelCatalog::AVAILABILITY,
            'amenities' => HotelCatalog::AMENITIES,
        ] + $this->hotels->availability()]);
    }
}
