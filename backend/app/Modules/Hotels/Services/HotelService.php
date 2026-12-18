<?php

namespace App\Modules\Hotels\Services;

use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Hotels\Models\Hotel;
use App\Modules\Hotels\Models\HotelRoom;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Agency-managed hotel listings. Must run inside an agency context. */
class HotelService
{
    public const MAX_ROOMS = 9;

    public const MAX_NIGHTS = 60;

    private const ROOM_FIELDS = ['name', 'description', 'max_adults', 'max_children', 'bed_type', 'size_sqm', 'board_basis', 'amenities', 'images', 'price_per_night', 'availability', 'is_active'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly AgencyServiceManager $services,
    ) {}

    /**
     * How hotels are offered. No hotel inventory provider adapter exists yet, so
     * availability always comes from the agency's own listings and is confirmed
     * by the agency after the request.
     */
    public function availability(): array
    {
        return ['mode' => 'listings', 'provider' => null, 'max_rooms' => self::MAX_ROOMS, 'max_nights' => self::MAX_NIGHTS];
    }

    /**
     * Creates or updates a hotel. When "rooms" is present it replaces the room
     * list: rooms with an id are updated, new ones created, missing ones deleted.
     */
    public function save(?Hotel $hotel, array $data): Hotel
    {
        $hotel ??= new Hotel;
        $agency = $this->context->require();
        $status = $data['status'] ?? $hotel->status ?? Hotel::STATUS_DRAFT;
        if ($status === Hotel::STATUS_PUBLISHED && ! $this->services->isEnabled($agency, 'hotels')) {
            throw new ApiException('Enable the hotels service (Website → Services) before publishing hotels.', 'service_not_enabled', 422, ['service_key' => 'hotels']);
        }
        $data = $this->slug($data, $hotel);
        foreach (['country_code', 'currency'] as $upper) {
            if (isset($data[$upper])) {
                $data[$upper] = strtoupper($data[$upper]);
            }
        }
        if (! $hotel->exists) {
            $data['currency'] ??= $agency->default_currency;
        }
        if (isset($data['amenities'])) {
            $data['amenities'] = array_values(array_unique($data['amenities']));
        }
        $creating = ! $hotel->exists;

        return DB::transaction(function () use ($hotel, $data, $creating) {
            $hotel->fill(Arr::except($data, ['rooms']))->save();
            if (array_key_exists('rooms', $data)) {
                $this->syncRooms($hotel, $data['rooms'] ?? []);
            }
            $creating
                ? $this->audit->log('hotel.created', $hotel, [], $hotel->only(['name', 'slug', 'status', 'city']))
                : $this->audit->logChanges('hotel.updated', $hotel);

            return $hotel->load(['destination', 'rooms']);
        });
    }

    public function delete(Hotel $hotel): void
    {
        $hotel->delete();
        $this->audit->log('hotel.deleted', $hotel, ['name' => $hotel->name]);
    }

    /**
     * Published hotels, optionally limited to those with an active room category
     * that can sleep the party. $filters are validated by the caller.
     */
    public function search(array $filters): Builder
    {
        $rooms = (int) ($filters['rooms'] ?? 1);
        $adults = isset($filters['adults']) ? (int) $filters['adults'] : null;
        $children = (int) ($filters['children'] ?? 0);
        $roomFilter = function ($q) use ($rooms, $adults, $children) {
            $q->where('is_active', true)->where('availability', '!=', 'sold_out');
            if ($adults !== null) {
                $q->where('max_adults', '>=', (int) ceil($adults / $rooms))
                    ->whereRaw('(max_adults + max_children) * ? >= ?', [$rooms, $adults + $children]);
            }
        };

        $query = Hotel::query()->published()->with('destination')
            ->withMin(['rooms as price_from' => fn ($q) => $roomFilter($q->whereNotNull('price_per_night'))], 'price_per_night')
            ->withCount(['rooms as matching_rooms' => $roomFilter]);
        if ($adults !== null) {
            $query->whereHas('rooms', $roomFilter);
        }
        if ($term = $filters['search'] ?? null) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('city', 'like', $like)->orWhere('address', 'like', $like));
        }
        if ($slug = $filters['destination'] ?? null) {
            $query->whereHas('destination', fn ($q) => $q->where('slug', $slug));
        }
        if ($country = $filters['country'] ?? null) {
            $query->where('country_code', strtoupper($country));
        }
        if ($stars = $filters['stars'] ?? null) {
            $query->where('star_rating', '>=', (int) $stars);
        }
        if ($type = $filters['property_type'] ?? null) {
            $query->where('property_type', $type);
        }
        foreach ($filters['amenities'] ?? [] as $amenity) {
            $query->whereJsonContains('amenities', $amenity);
        }

        return match ($filters['sort'] ?? 'recommended') {
            'price' => $query->orderByRaw('price_from is null')->orderBy('price_from')->orderBy('name'),
            'stars' => $query->orderByDesc('star_rating')->orderBy('name'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('name'),
        };
    }

    private function syncRooms(Hotel $hotel, array $rooms): void
    {
        $existing = $hotel->rooms()->get()->keyBy('id');
        $keep = [];
        foreach (array_values($rooms) as $i => $input) {
            $room = isset($input['id']) ? $existing->get((int) $input['id']) : null;
            if (isset($input['id']) && ! $room) {
                throw ApiException::notFound('Room category not found on this hotel.');
            }
            $room ??= new HotelRoom;
            $room->hotel_id = $hotel->getKey();
            $room->fill(Arr::only($input, self::ROOM_FIELDS) + ['sort_order' => $i])->save();
            $keep[] = $room->getKey();
        }
        $hotel->rooms()->whereNotIn('id', $keep)->delete();
    }

    /** Slugs are unique per agency, including soft-deleted hotels, which keep theirs. */
    private function slug(array $data, Hotel $hotel): array
    {
        $requested = $data['slug'] ?? null;
        if ($requested === null && $hotel->exists) {
            return $data;
        }
        $base = Str::limit(Str::slug($requested ?: ($data['name'] ?? '')) ?: Str::lower(Str::random(8)), 150, '');
        $taken = fn (string $s) => Hotel::withTrashed()->where('slug', $s)->when($hotel->exists, fn ($q) => $q->whereKeyNot($hotel->getKey()))->exists();
        $slug = $base;
        for ($n = 2; $taken($slug); $n++) {
            if ($requested) {
                throw ApiException::conflict('This URL slug is already used.', 'slug_taken');
            }
            $slug = $base.'-'.$n;
        }
        $data['slug'] = $slug;

        return $data;
    }
}
