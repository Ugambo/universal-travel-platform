<?php

namespace App\Modules\Visa\Services;

use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Visa\Models\VisaService;
use App\Support\Http\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The agency's visa assistance services. Must run inside an agency context. */
class VisaServiceManager
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly AgencyServiceManager $services,
    ) {}

    public function save(?VisaService $service, array $data): VisaService
    {
        $service ??= new VisaService;
        $agency = $this->context->require();
        $status = $data['status'] ?? $service->status ?? VisaService::STATUS_DRAFT;
        if ($status === VisaService::STATUS_PUBLISHED && ! $this->services->isEnabled($agency, 'visa_assistance')) {
            throw new ApiException('Enable the visa assistance service (Website → Services) before publishing visa services.', 'service_not_enabled', 422, ['service_key' => 'visa_assistance']);
        }
        foreach (['country_code', 'currency'] as $upper) {
            if (isset($data[$upper])) {
                $data[$upper] = strtoupper($data[$upper]);
            }
        }
        if (array_key_exists('requirements', $data)) {
            $data['requirements'] = array_values(array_map(fn (array $r) => [
                'label' => trim($r['label']),
                'description' => isset($r['description']) && trim((string) $r['description']) !== '' ? trim($r['description']) : null,
                'required' => (bool) ($r['required'] ?? true),
                'kind' => $r['kind'] ?? 'other',
            ], $data['requirements'] ?? []));
        }
        $data = $this->slug($data, $service);
        $creating = ! $service->exists;
        if ($creating) {
            $data['currency'] ??= $agency->default_currency;
        }

        return DB::transaction(function () use ($service, $data, $creating) {
            $service->fill($data)->save();
            $creating
                ? $this->audit->log('visa_service.created', $service, [], $service->only(['name', 'slug', 'status', 'country_code', 'visa_category']))
                : $this->audit->logChanges('visa_service.updated', $service);

            return $service;
        });
    }

    public function delete(VisaService $service): void
    {
        $service->delete();
        $this->audit->log('visa_service.deleted', $service, ['name' => $service->name]);
    }

    /** Published services with the public filters applied. $filters are validated by the caller. */
    public function search(array $filters): Builder
    {
        $query = VisaService::query()->published();
        if ($term = $filters['search'] ?? null) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('short_description', 'like', $like));
        }
        if ($country = $filters['country'] ?? null) {
            $query->where('country_code', strtoupper($country));
        }
        if ($category = $filters['category'] ?? null) {
            $query->where('visa_category', $category);
        }

        return $query->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('name');
    }

    private function slug(array $data, VisaService $service): array
    {
        if (! empty($data['slug'])) {
            $slug = $data['slug'];
            if (VisaService::withTrashed()->where('slug', $slug)->whereKeyNot($service->getKey() ?? 0)->exists()) {
                throw new ApiException('Another visa service already uses this URL slug.', 'slug_taken', 409, ['field' => 'slug']);
            }

            return $data;
        }
        if ($service->exists) {
            return $data;
        }
        $base = Str::slug($data['name']) ?: 'visa';
        $slug = Str::limit($base, 140, '');
        $n = 1;
        while (VisaService::withTrashed()->where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 140, '').'-'.(++$n);
        }

        return $data + ['slug' => $slug];
    }
}
