<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Customers\Models\Customer;
use App\Modules\Platform\Models\AgencySubscription;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/** Platform-wide statistics computed from live records (explicit cross-tenant read). */
class PlatformOverviewController extends Controller
{
    public function __invoke(TenantContext $context): JsonResponse
    {
        $data = $context->withoutTenancy(function () {
            $byStatus = Agency::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
            $subs = AgencySubscription::query()->whereIn('status', AgencySubscription::USABLE)
                ->join('subscription_plans', 'subscription_plans.id', '=', 'agency_subscriptions.subscription_plan_id')
                ->selectRaw('subscription_plans.name as plan, agency_subscriptions.status, count(*) as c')
                ->groupBy('subscription_plans.name', 'agency_subscriptions.status')->get();

            return [
                'agencies' => [
                    'total' => (int) $byStatus->sum(),
                    'active' => (int) ($byStatus[Agency::STATUS_ACTIVE] ?? 0),
                    'pending_verification' => (int) ($byStatus[Agency::STATUS_PENDING] ?? 0),
                    'suspended' => (int) ($byStatus[Agency::STATUS_SUSPENDED] ?? 0),
                    'trialing' => (int) $subs->where('status', AgencySubscription::STATUS_TRIALING)->sum('c'),
                ],
                'subscriptions' => $subs->map(fn ($r) => ['plan' => $r->plan, 'status' => $r->status, 'count' => (int) $r->c])->values(),
                'customers_total' => Customer::query()->count(),
                'staff_total' => User::query()->where('type', User::TYPE_STAFF)->count(),
                'recent_agencies' => Agency::query()->latest()->limit(5)->get(['uuid', 'name', 'slug', 'status', 'created_at']),
            ];
        });

        return response()->json(['data' => $data]);
    }
}
