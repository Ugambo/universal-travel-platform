<?php

namespace App\Modules\Platform\Http\Presenters;

use App\Modules\Platform\Models\SubscriptionChange;
use App\Modules\Platform\Models\SubscriptionEvent;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Support\FeatureCatalog;

/** Shapes subscription records for the agency (platform staff stay anonymous) and the platform. */
final class SubscriptionPresenter
{
    public const EVENTS = [
        'started' => 'Subscription started',
        'plan_changed' => 'Plan changed',
        'renewed' => 'Renewed',
        'change_requested' => 'Plan change requested',
        'change_scheduled' => 'Plan change scheduled',
        'change_withdrawn' => 'Request withdrawn',
        'change_rejected' => 'Request declined',
        'change_blocked' => 'Scheduled change not applied',
        'renewal_requested' => 'Renewal requested',
        'cancel_requested' => 'Cancellation scheduled',
        'cancel_withdrawn' => 'Cancellation withdrawn',
        'cancelled' => 'Cancelled',
        'past_due' => 'Period ended, not renewed',
        'expired' => 'Expired',
    ];

    public static function plan(SubscriptionPlan $p): array
    {
        return $p->only(['id', 'key', 'name', 'description', 'price_monthly', 'price_annual', 'currency', 'trial_days', 'max_staff', 'max_bookings_per_month', 'storage_mb', 'custom_domain_allowed', 'services', 'is_public', 'is_active', 'sort_order'])
            + ['features' => FeatureCatalog::normalize($p->features)];
    }

    public static function change(SubscriptionChange $c, bool $platform = false): array
    {
        return [
            'id' => $c->id,
            'kind' => $c->kind,
            'billing_cycle' => $c->billing_cycle,
            'status' => $c->status,
            'effective_at' => $c->effective_at?->toIso8601String(),
            'note' => $c->note,
            'decision_note' => $c->decision_note,
            'from_plan' => $c->fromPlan ? ['key' => $c->fromPlan->key, 'name' => $c->fromPlan->name] : null,
            'to_plan' => ['key' => $c->toPlan->key, 'name' => $c->toPlan->name, 'price' => $c->toPlan->priceFor($c->billing_cycle), 'currency' => $c->toPlan->currency],
            'requested_at' => $c->created_at?->toIso8601String(),
            'decided_at' => $c->decided_at?->toIso8601String(),
        ] + ($platform ? [
            'agency' => $c->agency ? ['uuid' => $c->agency->uuid, 'name' => $c->agency->name, 'slug' => $c->agency->slug, 'status' => $c->agency->status] : null,
            'requested_by' => $c->requester?->only(['id', 'name', 'email']),
        ] : []);
    }

    public static function event(SubscriptionEvent $e, bool $platform = false): array
    {
        return [
            'id' => $e->id,
            'event' => $e->event,
            'label' => self::EVENTS[$e->event] ?? $e->event,
            'plan' => $e->plan?->name,
            'data' => $e->data ?? [],
            'actor_type' => $e->actor_type,
            // Agencies see their own people; the platform operator is shown as "Platform".
            'actor' => match (true) {
                $e->actor_type === 'system' => 'Automatic',
                $e->actor_type === 'platform' && ! $platform => 'Platform',
                default => $e->actor?->name,
            },
            'created_at' => $e->created_at?->toIso8601String(),
        ];
    }
}
