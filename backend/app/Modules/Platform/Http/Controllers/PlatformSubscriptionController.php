<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Platform\Http\Presenters\SubscriptionPresenter;
use App\Modules\Platform\Models\SubscriptionChange;
use App\Modules\Platform\Services\SubscriptionLifecycle;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Platform\Support\SubscriptionRules;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Platform decisions on agency subscriptions, and the rules agencies work under. */
class PlatformSubscriptionController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionLifecycle $lifecycle,
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogger $audit,
    ) {}

    public function changes(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'scheduled', 'applied', 'rejected', 'withdrawn', 'open'])], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = $this->context->withoutTenancy(function () use ($data) {
            $query = SubscriptionChange::query()->with(['agency', 'toPlan', 'fromPlan', 'requester:id,name,email'])->latest('id');
            $status = $data['status'] ?? 'pending';
            $status === 'open' ? $query->whereIn('status', SubscriptionChange::OPEN) : $query->where('status', $status);

            return $query->paginate($data['per_page'] ?? 25);
        });

        return response()->json([
            'data' => collect($page->items())->map(fn ($c) => SubscriptionPresenter::change($c, true))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function approve(Request $request, int $change): JsonResponse
    {
        $data = $request->validate(['billing_cycle' => ['nullable', Rule::in(SubscriptionLifecycle::CYCLES)], 'force' => ['sometimes', 'boolean'], 'note' => ['nullable', 'string', 'max:1000']]);
        $done = $this->lifecycle->approve($this->find($change), $request->user(), $data['billing_cycle'] ?? null, (bool) ($data['force'] ?? false), $data['note'] ?? null);

        return response()->json(['message' => 'Request approved.', 'data' => $this->context->withoutTenancy(fn () => SubscriptionPresenter::change($done->fresh(['agency', 'toPlan', 'fromPlan', 'requester']), true))]);
    }

    public function reject(Request $request, int $change): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $done = $this->lifecycle->reject($this->find($change), $request->user(), $data['note']);

        return response()->json(['message' => 'Request declined.', 'data' => $this->context->withoutTenancy(fn () => SubscriptionPresenter::change($done->fresh(['agency', 'toPlan', 'fromPlan', 'requester']), true))]);
    }

    public function renew(Request $request, Agency $agency): JsonResponse
    {
        $data = $request->validate(['billing_cycle' => ['nullable', Rule::in(SubscriptionLifecycle::CYCLES)]]);
        $this->lifecycle->renew($agency, $request->user(), $data['billing_cycle'] ?? null);

        return response()->json(['message' => 'Subscription renewed.', 'data' => $this->subscriptions->summary($agency)]);
    }

    public function cancel(Request $request, Agency $agency): JsonResponse
    {
        $data = $request->validate(['immediately' => ['sometimes', 'boolean'], 'reason' => ['required', 'string', 'max:500']]);
        $this->lifecycle->cancelByPlatform($agency, $request->user(), (bool) ($data['immediately'] ?? false), $data['reason']);

        return response()->json(['message' => 'Subscription cancelled.', 'data' => $this->subscriptions->summary($agency)]);
    }

    public function rules(): JsonResponse
    {
        return response()->json(['data' => SubscriptionRules::get(), 'meta' => ['options' => SubscriptionRules::OPTIONS]]);
    }

    public function updateRules(Request $request): JsonResponse
    {
        $data = $request->validate([
            'upgrade_mode' => ['sometimes', Rule::in(SubscriptionRules::OPTIONS['upgrade_mode'])],
            'downgrade_mode' => ['sometimes', Rule::in(SubscriptionRules::OPTIONS['downgrade_mode'])],
            'renewal_mode' => ['sometimes', Rule::in(SubscriptionRules::OPTIONS['renewal_mode'])],
            'allow_cancel' => ['sometimes', 'boolean'],
            'grace_days' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'reminder_days' => ['sometimes', 'integer', 'min:1', 'max:60'],
        ]);
        $before = SubscriptionRules::get();
        $after = SubscriptionRules::put($data);
        $this->audit->log('platform.subscription_rules.updated', null, array_intersect_key($before, $data), array_intersect_key($after, $data));

        return response()->json(['data' => $after, 'meta' => ['options' => SubscriptionRules::OPTIONS]]);
    }

    private function find(int $id): SubscriptionChange
    {
        return $this->context->withoutTenancy(fn () => SubscriptionChange::query()->find($id)) ?? throw ApiException::notFound('Request not found.');
    }
}
