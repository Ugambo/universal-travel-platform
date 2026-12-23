<?php

namespace App\Modules\Platform\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Support\ServiceCatalog;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Customers\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;
use App\Modules\Platform\Models\AgencySubscription;
use App\Modules\Platform\Models\SubscriptionChange;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Platform\Support\SubscriptionRules;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Tenancy\TenantContext;
use App\Support\Query\LocalTimeCounts;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Platform-wide figures. Every number is a live query over all agencies' records
 * (an explicit, read-only bypass of tenant scoping); nothing is estimated, cached
 * or converted between currencies.
 *
 * Money: only payments verified with a gateway in live mode, or recorded by an
 * agency's staff (manual), count as collected. Test-mode payments are reported
 * separately and never added to the totals. The platform itself takes no
 * commission and no subscription payments, so "collected" is money agencies
 * received from their customers, and subscription values are the plan prices
 * recorded on each subscription, collected offline.
 */
class PlatformAnalytics
{
    public const RANGES = ['7d', '30d', '90d', '12m'];

    public function __construct(private readonly TenantContext $context) {}

    public function overview(string $range = '30d'): array
    {
        $tz = PlatformSettings::timezone();
        [$from, $to, $unit] = $this->window($range, $tz);

        return $this->context->withoutTenancy(fn () => [
            'range' => ['key' => $range, 'from' => $from->toIso8601String(), 'to' => $to->toIso8601String(), 'timezone' => $tz, 'bucket' => $unit],
            'agencies' => $this->agencies($from, $to),
            'subscriptions' => $this->subscriptions(),
            'customers' => [
                'total' => Customer::query()->count(),
                'new' => $this->between(Customer::query(), $from, $to)->count(),
            ],
            'staff_total' => User::query()->where('type', User::TYPE_STAFF)->count(),
            'bookings' => $this->bookings($from, $to, $unit, $tz),
            'payments' => $this->payments($from, $to),
            'top_agencies' => $this->topAgencies($from, $to),
            'attention' => $this->attention(),
            'recent_agencies' => Agency::query()->latest()->limit(5)->get(['uuid', 'name', 'slug', 'status', 'created_at']),
        ]);
    }

    /** @return array{Carbon, Carbon, string} */
    private function window(string $range, string $tz): array
    {
        $now = now($tz);

        return match ($range) {
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay(), 'day'],
            '90d' => [$now->copy()->subWeeks(12)->startOfWeek(), $now->copy()->endOfDay(), 'week'],
            '12m' => [$now->copy()->subMonthsNoOverflow(11)->startOfMonth(), $now->copy()->endOfDay(), 'month'],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), 'day'],
        };
    }

    private function between(Builder $query, Carbon $from, Carbon $to, string $column = 'created_at'): Builder
    {
        return $query->whereBetween($column, [$from->copy()->utc(), $to->copy()->utc()]);
    }

    private function agencies(Carbon $from, Carbon $to): array
    {
        $byStatus = Agency::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $trialing = AgencySubscription::query()->where('status', AgencySubscription::STATUS_TRIALING)->distinct()->count('agency_id');

        return [
            'total' => (int) $byStatus->sum(),
            'active' => (int) ($byStatus[Agency::STATUS_ACTIVE] ?? 0),
            'pending_verification' => (int) ($byStatus[Agency::STATUS_PENDING] ?? 0),
            'suspended' => (int) ($byStatus[Agency::STATUS_SUSPENDED] ?? 0),
            'trialing' => $trialing,
            'new' => $this->between(Agency::query(), $from, $to)->count(),
        ];
    }

    private function subscriptions(): array
    {
        $rows = AgencySubscription::query()->whereIn('agency_subscriptions.status', AgencySubscription::USABLE)
            ->join('subscription_plans', 'subscription_plans.id', '=', 'agency_subscriptions.subscription_plan_id')
            ->selectRaw('subscription_plans.key as plan_key, subscription_plans.name as plan, subscription_plans.sort_order as sort, agency_subscriptions.status, count(*) as c')
            ->groupBy('subscription_plans.key', 'subscription_plans.name', 'subscription_plans.sort_order', 'agency_subscriptions.status')
            ->toBase()->get();

        $byPlan = $rows->groupBy('plan_key')->map(function ($group, $key) {
            $count = fn (string $status) => (int) $group->where('status', $status)->sum('c');

            return [
                'plan_key' => $key, 'plan' => $group->first()->plan, 'sort' => (int) $group->first()->sort,
                'trialing' => $count(AgencySubscription::STATUS_TRIALING),
                'active' => $count(AgencySubscription::STATUS_ACTIVE),
                'past_due' => $count(AgencySubscription::STATUS_PAST_DUE),
                'total' => (int) $group->sum('c'),
            ];
        })->sortBy('sort')->values()->map(fn ($r) => collect($r)->except('sort')->all());

        $reminderDays = SubscriptionRules::get()['reminder_days'];
        $endingSoon = fn (string $status) => AgencySubscription::query()->where('status', $status)
            ->whereNotNull('ends_at')->whereBetween('ends_at', [now(), now()->addDays($reminderDays)])->count();
        // Monthly-equivalent value of paid periods now running, per currency (annual / 12).
        $recorded = AgencySubscription::query()->where('status', AgencySubscription::STATUS_ACTIVE)
            ->whereIn('billing_cycle', ['monthly', 'annual'])->where('price', '>', 0)
            ->selectRaw("currency, SUM(CASE WHEN billing_cycle = 'annual' THEN price / 12 ELSE price END) as monthly, count(*) as c")
            ->groupBy('currency')->orderBy('currency')->toBase()->get()
            ->map(fn ($r) => ['currency' => $r->currency, 'monthly_equivalent' => number_format((float) $r->monthly, 2, '.', ''), 'subscriptions' => (int) $r->c]);

        return [
            'by_plan' => $byPlan,
            'renewals_due' => $endingSoon(AgencySubscription::STATUS_ACTIVE),
            'trials_ending' => $endingSoon(AgencySubscription::STATUS_TRIALING),
            'ending_within_days' => $reminderDays,
            'past_due' => AgencySubscription::query()->where('status', AgencySubscription::STATUS_PAST_DUE)->count(),
            'cancelling' => AgencySubscription::query()->whereIn('status', AgencySubscription::USABLE)->whereNotNull('cancel_requested_at')->count(),
            'recorded_monthly_value' => $recorded,
        ];
    }

    private function bookings(Carbon $from, Carbon $to, string $unit, string $tz): array
    {
        $inRange = fn () => $this->between(Booking::query(), $from, $to);
        $counts = LocalTimeCounts::count($inRange(), 'created_at', $tz, fn ($at) => $this->bucketKey($at, $unit));

        $trend = [];
        for ($cursor = $from->copy(), $guard = 0; $cursor <= $to && $guard < 400; $guard++) {
            $key = $this->bucketKey($cursor, $unit);
            $trend[] = ['start' => $key, 'count' => (int) ($counts[$key] ?? 0)];
            $cursor = match ($unit) {
                'week' => $cursor->addWeek(), 'month' => $cursor->addMonthNoOverflow(), default => $cursor->addDay()
            };
        }

        return [
            'total' => Booking::query()->where('status', '!=', BookingStatus::DRAFT)->count(),
            'new' => array_sum($counts),
            'confirmed' => $this->between(Booking::query(), $from, $to, 'confirmed_at')->count(),
            'cancelled' => $this->between(Booking::query(), $from, $to, 'cancelled_at')->count(),
            'by_service' => $inRange()->select('service_key', DB::raw('COUNT(*) as n'))->groupBy('service_key')->orderByDesc('n')->orderBy('service_key')->toBase()->get()
                ->map(fn ($r) => ['service_key' => $r->service_key, 'label' => ServiceCatalog::all()[$r->service_key]['name'] ?? $r->service_key, 'count' => (int) $r->n]),
            'trend' => $trend,
        ];
    }

    private function bucketKey(CarbonInterface $at, string $unit): string
    {
        return match ($unit) {
            'week' => $at->copy()->startOfWeek()->toDateString(),
            'month' => $at->copy()->startOfMonth()->toDateString(),
            default => $at->toDateString(),
        };
    }

    /** Live gateway payments and staff-recorded payments: money agencies actually received. */
    private function counted(Builder $payments): Builder
    {
        return $payments->where(fn ($q) => $q->where('payments.gateway', Payment::MANUAL)->orWhere('payments.mode', 'live'));
    }

    private function payments(Carbon $from, Carbon $to): array
    {
        $succeeded = fn () => $this->between(Payment::query()->where('payments.status', Payment::SUCCEEDED), $from, $to, 'payments.paid_at');
        $money = fn ($rows) => $rows->map(fn ($r) => ['currency' => $r->currency, 'amount' => number_format((float) $r->amount, 2, '.', ''), 'payments' => (int) $r->n]);

        $collected = $this->counted($succeeded())->select('payments.currency', DB::raw('SUM(payments.amount) as amount'), DB::raw('COUNT(*) as n'))
            ->groupBy('payments.currency')->orderBy('payments.currency')->toBase()->get();
        $byGateway = $this->counted($succeeded())->select('payments.gateway', 'payments.currency', DB::raw('SUM(payments.amount) as amount'), DB::raw('COUNT(*) as n'))
            ->groupBy('payments.gateway', 'payments.currency')->orderBy('payments.gateway')->orderBy('payments.currency')->toBase()->get()
            ->map(fn ($r) => ['gateway' => $r->gateway, 'currency' => $r->currency, 'amount' => number_format((float) $r->amount, 2, '.', ''), 'payments' => (int) $r->n]);
        $test = $succeeded()->where('payments.mode', 'test')->where('payments.gateway', '!=', Payment::MANUAL)
            ->select('payments.currency', DB::raw('SUM(payments.amount) as amount'), DB::raw('COUNT(*) as n'))->groupBy('payments.currency')->orderBy('payments.currency')->toBase()->get();

        $refunded = $this->counted($this->between(Refund::query()->where('refunds.status', Refund::SUCCEEDED), $from, $to, 'refunds.completed_at')
            ->join('payments', 'payments.id', '=', 'refunds.payment_id'))
            ->select('refunds.currency', DB::raw('SUM(refunds.amount) as amount'), DB::raw('COUNT(*) as n'))->groupBy('refunds.currency')->orderBy('refunds.currency')->get();

        return [
            'collected' => $money($collected),
            'refunded' => $money($refunded),
            'by_gateway' => $byGateway,
            'test_mode' => $money($test),
        ];
    }

    private function topAgencies(Carbon $from, Carbon $to): array
    {
        $top = $this->between(Booking::query(), $from, $to)->select('agency_id', DB::raw('COUNT(*) as n'))
            ->groupBy('agency_id')->orderByDesc('n')->orderBy('agency_id')->limit(5)->pluck('n', 'agency_id');
        if ($top->isEmpty()) {
            return [];
        }
        $agencies = Agency::query()->whereIn('id', $top->keys())->get(['id', 'uuid', 'name', 'status'])->keyBy('id');
        $collected = $this->counted($this->between(Payment::query()->where('payments.status', Payment::SUCCEEDED), $from, $to, 'payments.paid_at'))
            ->whereIn('payments.agency_id', $top->keys())
            ->select('payments.agency_id', 'payments.currency', DB::raw('SUM(payments.amount) as amount'))
            ->groupBy('payments.agency_id', 'payments.currency')->orderBy('payments.currency')->get()->groupBy('agency_id');

        return $top->map(fn ($n, $id) => [
            'uuid' => $agencies[$id]->uuid, 'name' => $agencies[$id]->name, 'status' => $agencies[$id]->status,
            'bookings' => (int) $n,
            'collected' => ($collected[$id] ?? collect())->map(fn ($r) => ['currency' => $r->currency, 'amount' => number_format((float) $r->amount, 2, '.', '')])->values(),
        ])->values()->all();
    }

    private function attention(): array
    {
        $active = SupportTicket::query()->whereIn('status', SupportTicket::ACTIVE);

        return [
            'pending_verification' => Agency::query()->where('status', Agency::STATUS_PENDING)->count(),
            'subscription_requests' => SubscriptionChange::query()->where('status', SubscriptionChange::PENDING)->count(),
            'support_unassigned' => (clone $active)->whereNull('assigned_to')->count(),
            'support_urgent' => (clone $active)->where('priority', 'urgent')->count(),
            'domains_unverified' => AgencyDomain::query()->where('type', AgencyDomain::TYPE_CUSTOM)->whereNull('verified_at')->whereNotNull('last_check_error')->count(),
            'payments_needing_review' => Payment::query()->where('status', Payment::NEEDS_REVIEW)->count(),
        ];
    }
}
