<?php

namespace App\Modules\Hotels\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Hotels\Http\Resources\HotelResource;
use App\Modules\Hotels\Models\Hotel;
use App\Modules\Hotels\Services\HotelService;
use App\Modules\Hotels\Support\HotelCatalog;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Public hotel listings of the agency resolved from the host. */
class PublicHotelController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencyServiceManager $services,
        private readonly HotelService $hotels,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->ensureEnabled();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'destination' => ['nullable', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'stars' => ['nullable', 'integer', 'min:1', 'max:5'],
            'property_type' => ['nullable', Rule::in(array_keys(HotelCatalog::PROPERTY_TYPES))],
            'amenities' => ['nullable', 'array', 'max:10'],
            'amenities.*' => [Rule::in(array_keys(HotelCatalog::AMENITIES))],
            'rooms' => ['nullable', 'integer', 'min:1', 'max:'.HotelService::MAX_ROOMS, 'lte:adults'],
            'adults' => ['nullable', 'integer', 'min:1', 'max:50'],
            'children' => ['nullable', 'integer', 'min:0', 'max:50'],
            'sort' => ['nullable', 'in:recommended,price,stars,name'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ], ['rooms.lte' => 'Each room needs at least one adult.']);

        return HotelResource::collection($this->hotels->search($filters)->paginate((int) ($filters['per_page'] ?? 12))->withQueryString())
            ->additional(['meta' => [
                'amenities' => HotelCatalog::AMENITIES,
                'property_types' => HotelCatalog::PROPERTY_TYPES,
            ] + $this->hotels->availability()]);
    }

    public function show(string $slug): HotelResource
    {
        $this->ensureEnabled();
        $hotel = Hotel::query()->published()->where('slug', $slug)->with(['destination', 'rooms'])->first()
            ?? throw ApiException::notFound('Hotel not found.');

        return (new HotelResource($hotel))->additional(['meta' => ['amenities' => HotelCatalog::AMENITIES]]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->services->isEnabled($this->context->require(), 'hotels')) {
            throw ApiException::notFound('Hotels are not offered on this website.');
        }
    }
}
