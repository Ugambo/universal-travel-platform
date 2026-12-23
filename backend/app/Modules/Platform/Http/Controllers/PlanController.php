<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Platform\Http\Presenters\SubscriptionPresenter;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Support\FeatureCatalog;
use App\Modules\Platform\Support\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Public pricing list (central site). */
    public function publicIndex(): JsonResponse
    {
        return response()->json(['data' => SubscriptionPlan::query()->where('is_active', true)->where('is_public', true)->orderBy('sort_order')->get()->map(fn ($p) => $this->present($p))]);
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => SubscriptionPlan::query()->orderBy('sort_order')->get()->map(fn ($p) => $this->present($p)),
            'meta' => ['services' => collect(ServiceCatalog::all())->map(fn ($s, $key) => ['key' => $key] + $s)->values(), 'features' => FeatureCatalog::all()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $plan = SubscriptionPlan::query()->create($this->validated($request, null) + ['currency' => PlatformSettings::defaultCurrency()]);
        $this->audit->log('platform.plan.created', $plan, [], $plan->toArray());

        return response()->json(['data' => $this->present($plan)], 201);
    }

    public function update(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        $plan->fill($this->validated($request, $plan))->save();
        $this->audit->logChanges('platform.plan.updated', $plan);

        return response()->json(['data' => $this->present($plan)]);
    }

    private function validated(Request $request, ?SubscriptionPlan $plan): array
    {
        $data = $request->validate([
            'key' => [$plan ? 'sometimes' : 'required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/', Rule::unique('subscription_plans', 'key')->ignore($plan?->getKey())],
            'name' => [$plan ? 'sometimes' : 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'price_monthly' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'price_annual' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'currency' => ['sometimes', 'string', 'size:3', 'alpha:ascii'],
            'trial_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'max_staff' => ['nullable', 'integer', 'min:1'],
            'max_bookings_per_month' => ['nullable', 'integer', 'min:1'],
            'storage_mb' => ['nullable', 'integer', 'min:1'],
            'custom_domain_allowed' => ['sometimes', 'boolean'],
            'services' => ['nullable', 'array'],
            'services.*' => ['string', Rule::in(ServiceCatalog::keys())],
            'features' => ['nullable', 'array:'.implode(',', FeatureCatalog::keys())],
            'features.*' => ['boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
        if (isset($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        }
        if (array_key_exists('features', $data)) {
            $data['features'] = FeatureCatalog::normalize($data['features']);
        }

        return $data;
    }

    private function present(SubscriptionPlan $p): array
    {
        return SubscriptionPresenter::plan($p);
    }
}
