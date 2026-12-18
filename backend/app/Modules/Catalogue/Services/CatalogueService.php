<?php

namespace App\Modules\Catalogue\Services;

use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Catalogue\Models\Destination;
use App\Modules\Catalogue\Models\PackageCategory;
use App\Modules\Catalogue\Models\TourPackage;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Destination, category and package writes. Must run inside an agency context. */
class CatalogueService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly AgencyServiceManager $services,
    ) {}

    public function saveDestination(?Destination $destination, array $data): Destination
    {
        $destination ??= new Destination;
        $data = $this->normaliseSlug($data, $destination, 'name', Destination::class);
        if (isset($data['country_code'])) {
            $data['country_code'] = strtoupper($data['country_code']);
            // Domestic/international is relative to the agency's own country unless set explicitly.
            $data['scope'] ??= $data['country_code'] === $this->context->require()->country_code ? 'domestic' : 'international';
        }
        $creating = ! $destination->exists;
        $destination->fill($data)->save();

        $creating
            ? $this->audit->log('destination.created', $destination, [], $destination->only(['name', 'slug', 'status']))
            : $this->audit->logChanges('destination.updated', $destination);

        return $destination;
    }

    public function deleteDestination(Destination $destination): void
    {
        DB::transaction(function () use ($destination) {
            TourPackage::withTrashed()->where('destination_id', $destination->getKey())->update(['destination_id' => null]);
            $destination->delete();
        });
        $this->audit->log('destination.deleted', $destination, ['name' => $destination->name]);
    }

    public function saveCategory(?PackageCategory $category, array $data): PackageCategory
    {
        $category ??= new PackageCategory;
        $data = $this->normaliseSlug($data, $category, 'name', PackageCategory::class);
        $creating = ! $category->exists;
        $category->fill($data)->save();
        $creating
            ? $this->audit->log('package_category.created', $category, [], $category->only(['name', 'slug']))
            : $this->audit->logChanges('package_category.updated', $category);

        return $category;
    }

    public function deleteCategory(PackageCategory $category): void
    {
        DB::transaction(function () use ($category) {
            TourPackage::withTrashed()->where('category_id', $category->getKey())->update(['category_id' => null]);
            $category->delete();
        });
        $this->audit->log('package_category.deleted', $category, ['name' => $category->name]);
    }

    /**
     * Creates or updates a package. When "itinerary" or "prices" are present they
     * replace the stored lists in the given order (add, edit, reorder and delete in
     * one atomic save).
     */
    public function savePackage(?TourPackage $package, array $data): TourPackage
    {
        $package ??= new TourPackage;
        $agency = $this->context->require();

        if (($data['booking_mode'] ?? null) === 'instant') {
            throw new ApiException('Instant booking becomes available once an inventory provider and a payment gateway are connected. Use enquiry mode.', 'instant_requires_integration');
        }

        $status = $data['status'] ?? $package->status ?? TourPackage::STATUS_DRAFT;
        $serviceKey = $data['service_key'] ?? $package->service_key ?? 'tour_packages';
        if ($status === TourPackage::STATUS_PUBLISHED && ! $this->services->isEnabled($agency, $serviceKey)) {
            throw new ApiException('Enable this service (Website → Services) before publishing packages under it.', 'service_not_enabled', 422, ['service_key' => $serviceKey]);
        }

        $data = $this->normaliseSlug($data, $package, 'title', TourPackage::class);
        if (isset($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        } elseif (! $package->exists) {
            $data['currency'] = $agency->default_currency;
        }

        $creating = ! $package->exists;

        return DB::transaction(function () use ($package, $data, $creating) {
            $package->fill(Arr::except($data, ['itinerary', 'prices']))->save();

            if (array_key_exists('itinerary', $data)) {
                $package->itinerary()->delete();
                foreach (array_values($data['itinerary'] ?? []) as $i => $day) {
                    $package->itinerary()->create(Arr::only($day, ['day_number', 'title', 'description', 'meals', 'accommodation']) + ['sort_order' => $i]);
                }
            }
            if (array_key_exists('prices', $data)) {
                $package->prices()->delete();
                foreach (array_values($data['prices'] ?? []) as $i => $price) {
                    $package->prices()->create(Arr::only($price, ['price_type', 'label', 'amount', 'min_travellers']) + ['sort_order' => $i]);
                }
            }

            $creating
                ? $this->audit->log('package.created', $package, [], $package->only(['title', 'slug', 'status', 'price', 'currency']))
                : $this->audit->logChanges('package.updated', $package);

            return $package->load(['destination', 'category', 'itinerary', 'prices']);
        });
    }

    public function deletePackage(TourPackage $package): void
    {
        $package->delete();
        $this->audit->log('package.deleted', $package, ['title' => $package->title]);
    }

    /** Slugs are unique per agency (including soft-deleted rows, which keep their slug). */
    private function normaliseSlug(array $data, Model $model, string $source, string $class): array
    {
        $requested = $data['slug'] ?? null;
        if ($requested === null && $model->exists) {
            return $data;
        }
        $base = Str::slug($requested ?: ($data[$source] ?? '')) ?: Str::lower(Str::random(8));
        $base = Str::limit($base, 150, '');
        $slug = $base;
        $n = 2;
        $query = fn (string $s) => $class::query()->when(in_array('Illuminate\Database\Eloquent\SoftDeletes', class_uses_recursive($class), true), fn ($q) => $q->withTrashed())
            ->where('slug', $s)->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))->exists();
        while ($query($slug)) {
            if ($requested) {
                throw ApiException::conflict('This URL slug is already used.', 'slug_taken');
            }
            $slug = $base.'-'.$n++;
        }
        $data['slug'] = $slug;

        return $data;
    }
}
