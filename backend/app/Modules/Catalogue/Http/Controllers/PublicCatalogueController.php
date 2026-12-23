<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Catalogue\Http\Resources\DestinationResource;
use App\Modules\Catalogue\Http\Resources\PackageResource;
use App\Modules\Catalogue\Models\Destination;
use App\Modules\Catalogue\Models\PackageCategory;
use App\Modules\Catalogue\Models\TourPackage;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public catalogue of the agency resolved from the host. Only published items
 * are visible, and packages only under services the agency has enabled.
 */
class PublicCatalogueController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly AgencyServiceManager $services) {}

    public function destinations(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'size:2'],
            'scope' => ['nullable', 'in:domestic,international'],
            'featured' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);
        $query = Destination::query()->published()
            ->withCount(['packages' => fn (Builder $q) => $this->visiblePackages($q)]);
        if ($search = $request->query('search')) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('city', 'like', $like));
        }
        if ($country = $request->query('country')) {
            $query->where('country_code', strtoupper($country));
        }
        if ($scope = $request->query('scope')) {
            $query->where('scope', $scope);
        }
        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        return DestinationResource::collection($query->orderBy('sort_order')->orderBy('name')
            ->paginate((int) $request->query('per_page', 24))->withQueryString());
    }

    public function destination(string $slug): DestinationResource
    {
        $destination = Destination::query()->published()->where('slug', $slug)->first()
            ?? throw ApiException::notFound('Destination not found.');
        $destination->setRelation('packages', $this->visiblePackages($destination->packages()->getQuery())
            ->with(['destination', 'category'])->orderByDesc('is_featured')->orderBy('title')->limit(50)->get());

        return new DestinationResource($destination);
    }

    public function categories(): JsonResponse
    {
        $categories = PackageCategory::query()
            ->withCount(['packages' => fn (Builder $q) => $this->visiblePackages($q)])
            ->orderBy('sort_order')->orderBy('name')->get();

        return response()->json(['data' => $categories->map(fn ($c) => $c->only(['id', 'name', 'slug', 'description', 'packages_count']))->values()]);
    }

    public function packages(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'destination' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:150'],
            'service' => ['nullable', 'string', 'max:50'],
            'travel_type' => ['nullable', 'string', 'max:50'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'min_days' => ['nullable', 'integer', 'min:1'],
            'max_days' => ['nullable', 'integer', 'min:1'],
            'departure_from' => ['nullable', 'date'],
            'departure_to' => ['nullable', 'date'],
            'featured' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:featured,price,-price,duration,-duration,departure,newest'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);
        $query = $this->visiblePackages(TourPackage::query())->with(['destination', 'category']);
        $price = 'COALESCE(discounted_price, price)';

        if ($search = $filters['search'] ?? null) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('short_description', 'like', $like));
        }
        if ($slug = $filters['destination'] ?? null) {
            $query->whereHas('destination', fn ($q) => $q->published()->where('slug', $slug));
        }
        if ($slug = $filters['category'] ?? null) {
            $query->whereHas('category', fn (Builder $q) => $q->where('slug', $slug));
        }
        foreach (['service' => 'service_key', 'travel_type' => 'travel_type'] as $param => $column) {
            if ($value = $filters[$param] ?? null) {
                $query->where($column, $value);
            }
        }
        if (isset($filters['min_price'])) {
            $query->whereRaw("$price >= ?", [$filters['min_price']]);
        }
        if (isset($filters['max_price'])) {
            $query->whereRaw("$price <= ?", [$filters['max_price']]);
        }
        if (isset($filters['min_days'])) {
            $query->where('duration_days', '>=', $filters['min_days']);
        }
        if (isset($filters['max_days'])) {
            $query->where('duration_days', '<=', $filters['max_days']);
        }
        if (isset($filters['departure_from'])) {
            $query->whereDate('departure_date', '>=', $filters['departure_from']);
        }
        if (isset($filters['departure_to'])) {
            $query->whereDate('departure_date', '<=', $filters['departure_to']);
        }
        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        match ($filters['sort'] ?? 'featured') {
            'price' => $query->orderByRaw("$price asc"),
            '-price' => $query->orderByRaw("$price desc"),
            'duration' => $query->orderBy('duration_days'),
            '-duration' => $query->orderByDesc('duration_days'),
            'departure' => $query->orderByRaw('departure_date IS NULL')->orderBy('departure_date'),
            'newest' => $query->orderByDesc('created_at'),
            default => $query->orderByDesc('is_featured')->orderByDesc('updated_at'),
        };

        return PackageResource::collection($query->orderBy('id')->paginate((int) ($filters['per_page'] ?? 12))->withQueryString());
    }

    public function package(string $slug): PackageResource
    {
        $package = $this->visiblePackages(TourPackage::query())->where('slug', $slug)
            ->with(['destination', 'category', 'itinerary', 'prices'])->first()
            ?? throw ApiException::notFound('Package not found.');
        // A draft destination is not public: hide the link rather than leak it.
        if ($package->destination && $package->destination->status !== 'published') {
            $package->setRelation('destination', null);
        }

        return new PackageResource($package);
    }

    /**
     * @param  Builder<TourPackage>  $query
     * @return Builder<TourPackage>
     */
    private function visiblePackages(Builder $query): Builder
    {
        $enabled = array_column($this->services->list($this->context->require(), true), 'key');

        return $query->where($query->qualifyColumn('status'), TourPackage::STATUS_PUBLISHED)
            ->whereIn($query->qualifyColumn('service_key'), $enabled);
    }
}
