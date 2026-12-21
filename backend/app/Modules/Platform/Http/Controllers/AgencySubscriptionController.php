<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Http\Presenters\SubscriptionPresenter;
use App\Modules\Platform\Models\SubscriptionEvent;
use App\Modules\Platform\Services\SubscriptionLifecycle;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Platform\Services\SubscriptionUsage;
use App\Modules\Platform\Support\FeatureCatalog;
use App\Modules\Platform\Support\SubscriptionRules;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The agency's own subscription: usage, plan options under the platform rules, requests and history. */
class AgencySubscriptionController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionLifecycle $lifecycle,
        private readonly SubscriptionUsage $usage,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->state()]);
    }

    public function change(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_key' => ['required', 'string', 'max:50'],
            'billing_cycle' => ['required', Rule::in(SubscriptionLifecycle::CYCLES)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $change = $this->lifecycle->requestChange($this->context->require(), $request->user(), $data['plan_key'], $data['billing_cycle'], $data['note'] ?? null);
        $message = match ($change->status) {
            'applied' => "Your plan is now {$change->toPlan->name}.",
            'scheduled' => "The move to {$change->toPlan->name} is scheduled for the end of the current period.",
            default => "Request sent. The platform operator will confirm the move to {$change->toPlan->name}.",
        };

        return response()->json(['message' => $message, 'data' => $this->state()]);
    }

    public function renewal(Request $request): JsonResponse
    {
        $data = $request->validate(['billing_cycle' => ['nullable', Rule::in(SubscriptionLifecycle::CYCLES)], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->lifecycle->requestRenewal($this->context->require(), $request->user(), $data['billing_cycle'] ?? null, $data['note'] ?? null);

        return response()->json(['message' => 'Renewal requested. The platform operator will confirm it.', 'data' => $this->state()]);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $this->lifecycle->withdraw($this->context->require(), $request->user());

        return response()->json(['message' => 'Request withdrawn.', 'data' => $this->state()]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $sub = $this->lifecycle->cancel($this->context->require(), $request->user(), $data['reason'] ?? null);

        return response()->json(['message' => "Your subscription will end on {$sub->ends_at->toFormattedDateString()}.", 'data' => $this->state()]);
    }

    public function resume(Request $request): JsonResponse
    {
        $this->lifecycle->resume($this->context->require(), $request->user());

        return response()->json(['message' => 'Your subscription will continue.', 'data' => $this->state()]);
    }

    private function state(): array
    {
        $agency = $this->context->require();
        $rules = SubscriptionRules::get();
        $open = $this->lifecycle->openChange($agency);
        $measured = $this->usage->measure($agency);

        return [
            'subscription' => $this->subscriptions->summary($agency),
            'usage' => $this->usage->summary($agency, $this->subscriptions->activePlan($agency), $measured),
            'options' => array_map(fn ($o) => ['plan' => SubscriptionPresenter::plan($o['plan'])] + array_diff_key($o, ['plan' => 1]), $this->lifecycle->options($agency, $measured)),
            'open_change' => $open ? SubscriptionPresenter::change($open) : null,
            'rules' => ['allow_cancel' => $rules['allow_cancel'], 'renewal_mode' => $rules['renewal_mode'], 'grace_days' => $rules['grace_days']],
            'features' => FeatureCatalog::all(),
            'history' => SubscriptionEvent::query()->with(['plan:id,name', 'actor:id,name'])->latest('id')->limit(30)->get()->map(fn ($e) => SubscriptionPresenter::event($e))->values(),
        ];
    }
}
