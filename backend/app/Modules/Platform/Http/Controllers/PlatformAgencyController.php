<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Http\Requests\AgencyProfileRequest;
use App\Modules\Agencies\Http\Resources\AgencyResource;
use App\Modules\Agencies\Http\Resources\DomainResource;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Services\AgencyLifecycleService;
use App\Modules\Agencies\Services\AgencyRegistrationService;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Platform\Http\Presenters\SubscriptionPresenter;
use App\Modules\Platform\Models\SubscriptionEvent;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Services\SubscriptionLifecycle;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Platform\Services\SubscriptionUsage;
use App\Modules\Tenancy\TenantContext;
use App\Support\Query\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Super-admin agency management. Cross-tenant reads are explicit (withoutTenancy / runAs). */
class PlatformAgencyController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencyLifecycleService $lifecycle,
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogger $audit,
        private readonly SubscriptionLifecycle $subscriptionLifecycle,
        private readonly SubscriptionUsage $usage,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Agency::query()->with('primaryDomain');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return AgencyResource::collection(ListQuery::paginate($query, $request, ['name', 'slug', 'email', 'registration_number'], ['created_at', 'name', 'status']));
    }

    public function store(Request $request, AgencyRegistrationService $registration): JsonResponse
    {
        $data = $request->validate(array_merge(AgencyProfileRequest::profileRules(true), [
            'slug' => ['required', 'string', 'max:63'],
            'status' => ['sometimes', Rule::in([Agency::STATUS_PENDING, Agency::STATUS_ACTIVE])],
            'plan_key' => ['nullable', 'string', 'exists:subscription_plans,key'],
            'billing_cycle' => ['sometimes', 'in:trial,monthly,annual,custom'],
            'services' => ['sometimes', 'array'],
            'services.*' => ['string', Rule::in(ServiceCatalog::keys())],
            'owner.name' => ['required', 'string', 'max:255'],
            'owner.email' => ['required', 'email', 'max:255'],
        ]));
        $profile = collect($data)->only(array_keys(AgencyProfileRequest::profileRules(true)))->all();
        $profile['default_currency'] = strtoupper($profile['default_currency']);
        $profile['slug'] = $data['slug'];

        $agency = $registration->register($profile, $data['owner'], array_filter([
            'status' => $data['status'] ?? Agency::STATUS_ACTIVE,
            'plan_key' => $data['plan_key'] ?? null,
            'billing_cycle' => $data['billing_cycle'] ?? null,
            'services' => $data['services'] ?? null,
        ], fn ($v) => $v !== null));

        return (new AgencyResource($agency->load('primaryDomain')))->response()->setStatusCode(201);
    }

    public function show(Agency $agency, AgencyServiceManager $services): JsonResponse
    {
        $agency->load('primaryDomain');
        $stats = $this->context->runAs($agency, fn () => [
            'customers' => Customer::query()->count(),
            'staff' => AgencyMembership::query()->where('agency_id', $agency->getKey())->count(),
            'domains' => AgencyDomain::query()->count(),
        ]);

        return response()->json(['data' => [
            'agency' => (new AgencyResource($agency))->resolve(),
            'subscription' => $this->subscriptions->summary($agency),
            'usage' => $this->usage->summary($agency, $this->subscriptions->activePlan($agency)),
            'open_change' => ($open = $this->subscriptionLifecycle->openChange($agency)) ? SubscriptionPresenter::change($open, true) : null,
            'subscription_history' => $this->context->withoutTenancy(fn () => SubscriptionEvent::query()->where('agency_id', $agency->getKey())->with(['plan:id,name', 'actor:id,name'])->latest('id')->limit(50)->get()->map(fn ($e) => SubscriptionPresenter::event($e, true))->values()),
            'services' => $services->list($agency),
            'domains' => $this->context->runAs($agency, fn () => DomainResource::collection(AgencyDomain::query()->get())->resolve()),
            'owners' => AgencyMembership::query()->where('agency_id', $agency->getKey())->whereHas('role', fn ($q) => $q->where('key', 'agency_owner'))->with('user:id,name,email')->get()->map(fn ($m) => $m->user?->only(['id', 'name', 'email']))->values(),
            'stats' => $stats,
        ]]);
    }

    public function update(AgencyProfileRequest $request, Agency $agency): AgencyResource
    {
        $agency->fill($request->profile())->save();
        $this->audit->logChanges('agency.profile.updated', $agency, ['by' => 'platform']);

        return new AgencyResource($agency->load('primaryDomain'));
    }

    public function verify(Agency $agency): AgencyResource
    {
        return new AgencyResource($this->lifecycle->verify($agency));
    }

    public function suspend(Request $request, Agency $agency): AgencyResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return new AgencyResource($this->lifecycle->suspend($agency, $data['reason']));
    }

    public function reactivate(Agency $agency): AgencyResource
    {
        return new AgencyResource($this->lifecycle->reactivate($agency));
    }

    public function changeSubscription(Request $request, Agency $agency): JsonResponse
    {
        $data = $request->validate([
            'plan_key' => ['required', 'string', 'exists:subscription_plans,key'],
            'billing_cycle' => ['required', 'in:trial,monthly,annual,custom'],
            'force' => ['sometimes', 'boolean'],
        ]);
        $plan = SubscriptionPlan::query()->where('key', $data['plan_key'])->firstOrFail();
        $this->subscriptionLifecycle->changeByPlatform($agency, $request->user(), $plan, $data['billing_cycle'], (bool) ($data['force'] ?? false));

        return response()->json(['data' => $this->subscriptions->summary($agency)]);
    }
}
