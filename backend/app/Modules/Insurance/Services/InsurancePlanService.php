<?php

namespace App\Modules\Insurance\Services;

use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Insurance\Models\InsurancePlan;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The agency's travel insurance plans. Must run inside an agency context. */
class InsurancePlanService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly AgencyServiceManager $services,
    ) {}

    /**
     * How insurance is offered. No insurer API adapter exists, so quotes come
     * from the agency's plans and every policy is issued by the insurer after
     * the request.
     */
    public function availability(): array
    {
        return ['mode' => 'plans', 'provider' => null];
    }

    public function save(?InsurancePlan $plan, array $data): InsurancePlan
    {
        $plan ??= new InsurancePlan;
        $agency = $this->context->require();
        $status = $data['status'] ?? $plan->status ?? 'draft';
        if ($status === InsurancePlan::STATUS_PUBLISHED && ! $this->services->isEnabled($agency, 'travel_insurance')) {
            throw new ApiException('Enable the travel insurance service (Website → Services) before publishing plans.', 'service_not_enabled', 422, ['service_key' => 'travel_insurance']);
        }
        $min = array_key_exists('min_age', $data) ? $data['min_age'] : $plan->min_age;
        $max = array_key_exists('max_age', $data) ? $data['max_age'] : $plan->max_age;
        if ($min !== null && $max !== null && $max < $min) {
            throw ValidationException::withMessages(['max_age' => 'The maximum age must be at least the minimum age.']);
        }
        if (isset($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        }
        if (array_key_exists('regions', $data)) {
            $data['regions'] = array_values(array_unique($data['regions'] ?? []));
        }
        if (array_key_exists('benefits', $data)) {
            $data['benefits'] = array_values(array_map(fn (array $b) => ['label' => trim($b['label']), 'limit' => trim((string) $b['limit'])], $data['benefits'] ?? []));
        }
        $data = $this->slug($data, $plan);
        $creating = ! $plan->exists;
        if ($creating) {
            $data['currency'] ??= $agency->default_currency;
        }

        return DB::transaction(function () use ($plan, $data, $creating) {
            $plan->fill($data)->save();
            $creating
                ? $this->audit->log('insurance_plan.created', $plan, [], $plan->only(['name', 'slug', 'insurer_name', 'status']))
                : $this->audit->logChanges('insurance_plan.updated', $plan);

            return $plan;
        });
    }

    public function delete(InsurancePlan $plan): void
    {
        $plan->delete();
        $this->audit->log('insurance_plan.deleted', $plan, ['name' => $plan->name]);
    }

    private function slug(array $data, InsurancePlan $plan): array
    {
        if (! empty($data['slug'])) {
            if (InsurancePlan::withTrashed()->where('slug', $data['slug'])->whereKeyNot($plan->getKey() ?? 0)->exists()) {
                throw new ApiException('Another plan already uses this URL slug.', 'slug_taken', 409, ['field' => 'slug']);
            }

            return $data;
        }
        if ($plan->exists) {
            return $data;
        }
        $base = Str::limit(Str::slug($data['name']) ?: 'plan', 140, '');
        $slug = $base;
        $n = 1;
        while (InsurancePlan::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$n);
        }

        return $data + ['slug' => $slug];
    }
}
