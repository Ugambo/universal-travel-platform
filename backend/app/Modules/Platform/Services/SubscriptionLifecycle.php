<?php

namespace App\Modules\Platform\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Support\Money;
use App\Modules\Platform\Models\AgencySubscription;
use App\Modules\Platform\Models\SubscriptionChange;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Support\SubscriptionRules;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Plan changes, renewals, cancellation and expiry under the platform's
 * subscription rules. Nothing here takes payment: the platform records the
 * contracted price of each period and the operator collects it offline.
 */
class SubscriptionLifecycle
{
    public const CYCLES = ['monthly', 'annual'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionUsage $usage,
        private readonly SubscriptionNotifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    /** Plans an agency may choose itself. */
    public function selectablePlans(): Collection
    {
        return SubscriptionPlan::query()->where('is_active', true)->where('is_public', true)->where('key', '!=', 'free_trial')->orderBy('sort_order')->get();
    }

    public function currentPlan(Agency $agency): ?AgencySubscription
    {
        $current = $this->subscriptions->current($agency);

        return $current?->isUsable() ? $current : null;
    }

    public function openChange(Agency $agency): ?SubscriptionChange
    {
        return $this->context->withoutTenancy(fn () => SubscriptionChange::query()->where('agency_id', $agency->getKey())->whereIn('status', SubscriptionChange::OPEN)->with(['toPlan', 'fromPlan'])->latest('id')->first());
    }

    /** upgrade | downgrade | change, compared on the price of the chosen cycle. */
    public function kind(?AgencySubscription $current, SubscriptionPlan $to, string $cycle): string
    {
        $from = $current?->plan;
        if (! $current || ! $from || $from->isTrial()) {
            return 'upgrade';
        }
        if ($from->is($to)) {
            if ($current->billing_cycle === $cycle) {
                throw ApiException::conflict("You are already on the {$to->name} plan, billed {$cycle}.", 'plan_unchanged');
            }

            return 'change';
        }
        $diff = Money::toMinor($to->priceFor($cycle)) <=> Money::toMinor($from->priceFor($cycle));

        return $diff > 0 ? 'upgrade' : ($diff < 0 ? 'downgrade' : 'change');
    }

    /** How a change of this kind takes effect: request | immediate | period_end. */
    public function mode(string $kind, ?AgencySubscription $current): string
    {
        $rules = SubscriptionRules::get();
        $mode = $kind === 'downgrade' ? $rules['downgrade_mode'] : $rules['upgrade_mode'];
        if ($mode === 'period_end' && ($current?->ends_at === null || $current->plan?->isTrial())) {
            return 'immediate';
        }

        return $mode;
    }

    /** Options shown to the agency for each selectable plan. */
    public function options(Agency $agency, ?array $measured = null): array
    {
        $current = $this->currentPlan($agency);
        $measured ??= $this->usage->measure($agency);

        return $this->selectablePlans()->map(function (SubscriptionPlan $plan) use ($agency, $current, $measured) {
            $cycles = [];
            foreach (self::CYCLES as $cycle) {
                try {
                    $kind = $this->kind($current, $plan, $cycle);
                    $cycles[$cycle] = ['kind' => $kind, 'mode' => $this->mode($kind, $current), 'price' => $plan->priceFor($cycle)];
                } catch (ApiException) {
                    $cycles[$cycle] = null; // current plan and cycle
                }
            }

            return ['plan' => $plan, 'cycles' => $cycles, 'conflicts' => $this->usage->conflicts($agency, $plan, $measured)];
        })->all();
    }

    // ── Agency actions ────────────────────────────────────────────

    public function requestChange(Agency $agency, User $user, string $planKey, string $cycle, ?string $note): SubscriptionChange
    {
        $plan = $this->selectablePlans()->firstWhere('key', $planKey)
            ?? throw new ApiException('This plan is not available.', 'plan_unavailable', 422, ['field' => 'plan_key']);

        return DB::transaction(function () use ($agency, $user, $plan, $cycle, $note) {
            $current = $this->lockCurrent($agency);
            $this->assertNoOpenChange($agency);
            $kind = $this->kind($current, $plan, $cycle);
            $this->assertFits($agency, $plan);
            $mode = $this->mode($kind, $current);
            $actor = ['type' => 'agency', 'id' => $user->getKey()];

            $change = $this->context->withoutTenancy(fn () => SubscriptionChange::query()->create([
                'agency_id' => $agency->getKey(), 'agency_subscription_id' => $current?->getKey(), 'from_plan_id' => $current?->subscription_plan_id,
                'to_plan_id' => $plan->getKey(), 'kind' => $kind, 'billing_cycle' => $cycle,
                'status' => match ($mode) {
                    'immediate' => SubscriptionChange::APPLIED, 'period_end' => SubscriptionChange::SCHEDULED, default => SubscriptionChange::PENDING
                },
                'effective_at' => match ($mode) {
                    'immediate' => now(), 'period_end' => $current?->ends_at, default => null
                },
                'note' => $note, 'requested_by' => $user->getKey(),
            ]));
            $this->audit->log('subscription.change_requested', $change, [], ['plan' => $plan->key, 'cycle' => $cycle, 'kind' => $kind, 'mode' => $mode], agencyId: $agency->getKey());

            if ($mode === 'immediate') {
                $this->subscriptions->subscribe($agency, $plan, $cycle, null, $actor);
                $this->notifier->send($agency, 'subscription.changed', "Your plan is now {$plan->name}", [
                    "{$agency->name} is now on the {$plan->name} plan, billed {$cycle}, at ".$this->money($plan->priceFor($cycle), $plan->currency).'.',
                ], (float) $plan->priceFor($cycle) > 0);
            } elseif ($mode === 'period_end') {
                $this->subscriptions->record($agency, $current, 'change_scheduled', $plan, ['billing_cycle' => $cycle, 'effective_at' => $change->effective_at?->toIso8601String()], $actor);
                $this->notifier->send($agency, 'subscription.change_scheduled', "Plan change scheduled: {$plan->name}", [
                    "{$agency->name} moves to the {$plan->name} plan on {$change->effective_at?->toFormattedDateString()}, when the current period ends. Until then nothing changes.",
                ]);
            } else {
                $this->subscriptions->record($agency, $current, 'change_requested', $plan, ['billing_cycle' => $cycle, 'kind' => $kind], $actor);
                $this->notifier->send($agency, 'subscription.change_requested', "Plan change requested: {$plan->name}", [
                    "We received the request to move {$agency->name} to the {$plan->name} plan ({$cycle}). The platform operator will confirm it; your current plan stays in place until then.",
                ]);
            }

            return $change->fresh(['toPlan', 'fromPlan']);
        });
    }

    public function requestRenewal(Agency $agency, User $user, ?string $cycle, ?string $note): SubscriptionChange
    {
        return DB::transaction(function () use ($agency, $user, $cycle, $note) {
            $current = $this->lockCurrent($agency);
            if (! $current || $current->plan->isTrial()) {
                throw ApiException::conflict('Choose a plan to continue after the trial.', 'renewal_not_applicable');
            }
            if ($current->ends_at === null) {
                throw ApiException::conflict('This subscription has no end date, so it does not need renewing.', 'renewal_not_applicable');
            }
            $this->assertNoOpenChange($agency);
            $cycle ??= in_array($current->billing_cycle, self::CYCLES, true) ? $current->billing_cycle : 'monthly';
            $change = $this->context->withoutTenancy(fn () => SubscriptionChange::query()->create([
                'agency_id' => $agency->getKey(), 'agency_subscription_id' => $current->getKey(), 'from_plan_id' => $current->subscription_plan_id,
                'to_plan_id' => $current->subscription_plan_id, 'kind' => 'renewal', 'billing_cycle' => $cycle, 'status' => SubscriptionChange::PENDING,
                'note' => $note, 'requested_by' => $user->getKey(),
            ]));
            $this->subscriptions->record($agency, $current, 'renewal_requested', $current->plan, ['billing_cycle' => $cycle], ['type' => 'agency', 'id' => $user->getKey()]);
            $this->audit->log('subscription.renewal_requested', $change, [], ['cycle' => $cycle], agencyId: $agency->getKey());

            return $change->fresh(['toPlan', 'fromPlan']);
        });
    }

    public function withdraw(Agency $agency, User $user): void
    {
        $change = $this->openChange($agency) ?? throw ApiException::notFound('There is no open plan change.');
        $this->context->withoutTenancy(fn () => $change->forceFill(['status' => SubscriptionChange::WITHDRAWN, 'decided_at' => now()])->save());
        $this->subscriptions->record($agency, null, 'change_withdrawn', $change->toPlan, ['kind' => $change->kind], ['type' => 'agency', 'id' => $user->getKey()]);
        $this->audit->log('subscription.change_withdrawn', $change, [], [], agencyId: $agency->getKey());
    }

    public function cancel(Agency $agency, User $user, ?string $reason): AgencySubscription
    {
        if (! SubscriptionRules::get()['allow_cancel']) {
            throw ApiException::forbidden('Cancellation is arranged with the platform operator. Contact them to cancel.', 'cancel_not_allowed');
        }

        return DB::transaction(function () use ($agency, $user, $reason) {
            $current = $this->lockCurrent($agency) ?? throw ApiException::conflict('There is no active subscription to cancel.', 'subscription_inactive');
            if ($current->ends_at === null) {
                throw ApiException::conflict('This subscription has no end date; the platform operator ends it on request.', 'cancel_not_allowed');
            }
            if ($current->cancel_requested_at) {
                throw ApiException::conflict('Cancellation is already scheduled.', 'already_cancelled');
            }
            $this->context->withoutTenancy(fn () => $current->forceFill(['cancel_requested_at' => now(), 'auto_renew' => false])->save());
            $this->withdrawOpen($agency, 'Withdrawn because the subscription was cancelled.');
            $this->subscriptions->record($agency, $current, 'cancel_requested', $current->plan, ['reason' => $reason, 'ends_at' => $current->ends_at->toIso8601String()], ['type' => 'agency', 'id' => $user->getKey()]);
            $this->audit->log('subscription.cancel_requested', $current, [], ['reason' => $reason], agencyId: $agency->getKey());
            $this->notifier->send($agency, 'subscription.cancel_requested', 'Your subscription will end', [
                "{$agency->name}'s {$current->plan->name} plan ends on {$current->ends_at->toFormattedDateString()} and will not continue. You can undo this until then.",
            ]);

            return $current;
        });
    }

    public function resume(Agency $agency, User $user): AgencySubscription
    {
        return DB::transaction(function () use ($agency, $user) {
            $current = $this->lockCurrent($agency);
            if (! $current?->cancel_requested_at) {
                throw ApiException::conflict('The subscription is not scheduled to end.', 'not_cancelled');
            }
            $this->context->withoutTenancy(fn () => $current->forceFill(['cancel_requested_at' => null, 'auto_renew' => true])->save());
            $this->subscriptions->record($agency, $current, 'cancel_withdrawn', $current->plan, [], ['type' => 'agency', 'id' => $user->getKey()]);
            $this->audit->log('subscription.cancel_withdrawn', $current, agencyId: $agency->getKey());

            return $current;
        });
    }

    // ── Platform actions ──────────────────────────────────────────

    public function approve(SubscriptionChange $change, User $admin, ?string $cycle, bool $force, ?string $note): SubscriptionChange
    {
        return $this->context->withoutTenancy(fn () => DB::transaction(function () use ($change, $admin, $cycle, $force, $note) {
            $change = SubscriptionChange::query()->lockForUpdate()->findOrFail($change->getKey());
            if ($change->status !== SubscriptionChange::PENDING) {
                throw ApiException::conflict('This request has already been decided.', 'change_not_pending');
            }
            $agency = $change->agency;
            $plan = $change->toPlan;
            $cycle ??= $change->billing_cycle;
            $actor = ['type' => 'platform', 'id' => $admin->getKey()];
            if ($change->kind === 'renewal') {
                $this->renewPeriod($agency, $cycle, $actor);
            } else {
                if (! $force) {
                    $this->assertFits($agency, $plan);
                }
                $this->subscriptions->subscribe($agency, $plan, $cycle, null, $actor);
            }
            $change->forceFill(['status' => SubscriptionChange::APPLIED, 'billing_cycle' => $cycle, 'effective_at' => now(), 'decided_by' => $admin->getKey(), 'decided_at' => now(), 'decision_note' => $note])->save();
            $this->audit->log('platform.subscription.change_approved', $change, [], ['plan' => $plan->key, 'cycle' => $cycle, 'force' => $force], agencyId: $agency->getKey());
            $this->notifier->send($agency, 'subscription.change_approved', $change->kind === 'renewal' ? 'Subscription renewed' : "Your plan is now {$plan->name}", array_values(array_filter([
                $change->kind === 'renewal'
                    ? "{$agency->name}'s {$plan->name} plan has been renewed ({$cycle})."
                    : "The platform operator confirmed the move to the {$plan->name} plan ({$cycle}). It applies now.",
                $note,
            ])), (float) $plan->priceFor($cycle) > 0);

            return $change;
        }));
    }

    public function reject(SubscriptionChange $change, User $admin, string $note): SubscriptionChange
    {
        return $this->context->withoutTenancy(fn () => DB::transaction(function () use ($change, $admin, $note) {
            $change = SubscriptionChange::query()->lockForUpdate()->findOrFail($change->getKey());
            if ($change->status !== SubscriptionChange::PENDING) {
                throw ApiException::conflict('This request has already been decided.', 'change_not_pending');
            }
            $change->forceFill(['status' => SubscriptionChange::REJECTED, 'decided_by' => $admin->getKey(), 'decided_at' => now(), 'decision_note' => $note])->save();
            $this->subscriptions->record($change->agency, null, 'change_rejected', $change->toPlan, ['kind' => $change->kind, 'note' => $note], ['type' => 'platform', 'id' => $admin->getKey()]);
            $this->audit->log('platform.subscription.change_rejected', $change, [], ['note' => $note], agencyId: $change->agency_id);
            $this->notifier->send($change->agency, 'subscription.change_rejected', 'Plan change not approved', [
                "The request to move {$change->agency->name} to the {$change->toPlan->name} plan was not approved.", $note,
            ]);

            return $change;
        }));
    }

    public function renew(Agency $agency, User $admin, ?string $cycle): AgencySubscription
    {
        return DB::transaction(function () use ($agency, $admin, $cycle) {
            $sub = $this->renewPeriod($agency, $cycle, ['type' => 'platform', 'id' => $admin->getKey()]);
            $this->withdrawOpen($agency, 'Superseded: the platform renewed the subscription.', 'renewal');
            $this->audit->log('platform.subscription.renewed', $sub, [], ['cycle' => $sub->billing_cycle, 'ends_at' => $sub->ends_at?->toIso8601String()], agencyId: $agency->getKey());
            $this->notifier->send($agency, 'subscription.renewed', 'Subscription renewed', [
                "{$agency->name}'s {$sub->plan->name} plan now runs until {$sub->ends_at?->toFormattedDateString()}.",
            ], (float) $sub->price > 0);

            return $sub;
        });
    }

    public function changeByPlatform(Agency $agency, User $admin, SubscriptionPlan $plan, string $cycle, bool $force): AgencySubscription
    {
        return DB::transaction(function () use ($agency, $admin, $plan, $cycle, $force) {
            $this->lockCurrent($agency);
            if (! $force) {
                $this->assertFits($agency, $plan);
            }
            $sub = $this->subscriptions->subscribe($agency, $plan, $cycle, null, ['type' => 'platform', 'id' => $admin->getKey()]);
            $this->withdrawOpen($agency, 'Superseded by a plan change made by the platform.');
            $this->audit->log('agency.subscription.changed', $sub, [], ['plan' => $plan->key, 'cycle' => $cycle, 'force' => $force], agencyId: $agency->getKey());

            return $sub;
        });
    }

    public function cancelByPlatform(Agency $agency, User $admin, bool $immediately, ?string $reason): void
    {
        DB::transaction(function () use ($agency, $admin, $immediately, $reason) {
            $current = $this->lockCurrent($agency) ?? throw ApiException::conflict('There is no active subscription.', 'subscription_inactive');
            $actor = ['type' => 'platform', 'id' => $admin->getKey()];
            if ($immediately || $current->ends_at === null) {
                $this->context->withoutTenancy(fn () => $current->forceFill(['status' => AgencySubscription::STATUS_CANCELLED, 'cancelled_at' => now(), 'auto_renew' => false])->save());
                $this->subscriptions->record($agency, $current, 'cancelled', $current->plan, ['reason' => $reason], $actor);
            } else {
                $this->context->withoutTenancy(fn () => $current->forceFill(['cancel_requested_at' => now(), 'auto_renew' => false])->save());
                $this->subscriptions->record($agency, $current, 'cancel_requested', $current->plan, ['reason' => $reason, 'ends_at' => $current->ends_at->toIso8601String()], $actor);
            }
            $this->withdrawOpen($agency, 'Withdrawn because the subscription was cancelled.');
            $this->audit->log('platform.subscription.cancelled', $current, [], ['immediately' => $immediately, 'reason' => $reason], agencyId: $agency->getKey());
        });
    }

    // ── Scheduled processing ──────────────────────────────────────

    /** Applies scheduled changes, renews or lapses ended periods, sends reminders. */
    public function process(?Carbon $now = null): array
    {
        $now ??= now();
        $rules = SubscriptionRules::get();
        $counts = ['applied' => 0, 'renewed' => 0, 'past_due' => 0, 'expired' => 0, 'cancelled' => 0, 'reminded' => 0, 'blocked' => 0];

        return $this->context->withoutTenancy(function () use ($now, $rules, &$counts) {
            foreach (SubscriptionChange::query()->where('status', SubscriptionChange::SCHEDULED)->where('effective_at', '<=', $now)->with(['agency', 'toPlan'])->get() as $change) {
                DB::transaction(function () use ($change, &$counts) {
                    $conflicts = $this->usage->conflicts($change->agency, $change->toPlan);
                    if ($conflicts) {
                        $change->forceFill(['status' => SubscriptionChange::REJECTED, 'decided_at' => now(), 'decision_note' => 'Not applied: '.implode(' ', array_column($conflicts, 'message'))])->save();
                        $this->subscriptions->record($change->agency, null, 'change_blocked', $change->toPlan, ['conflicts' => array_column($conflicts, 'message')]);
                        $this->notifier->send($change->agency, 'subscription.change_blocked', 'Scheduled plan change not applied', [
                            "{$change->agency->name} could not move to the {$change->toPlan->name} plan:", ...array_column($conflicts, 'message'),
                        ]);
                        $counts['blocked']++;

                        return;
                    }
                    $this->subscriptions->subscribe($change->agency, $change->toPlan, $change->billing_cycle);
                    $change->forceFill(['status' => SubscriptionChange::APPLIED])->save();
                    $this->notifier->send($change->agency, 'subscription.changed', "Your plan is now {$change->toPlan->name}", [
                        "As scheduled, {$change->agency->name} is now on the {$change->toPlan->name} plan.",
                    ], (float) $change->toPlan->priceFor($change->billing_cycle) > 0);
                    $counts['applied']++;
                });
            }

            $ended = AgencySubscription::query()->whereIn('status', [AgencySubscription::STATUS_TRIALING, AgencySubscription::STATUS_ACTIVE])
                ->whereNotNull('ends_at')->where('ends_at', '<=', $now)->with(['plan', 'agency'])->get();
            foreach ($ended as $sub) {
                DB::transaction(function () use ($sub, $rules, &$counts) {
                    $agency = $sub->agency;
                    if ($sub->cancel_requested_at) {
                        $sub->forceFill(['status' => AgencySubscription::STATUS_CANCELLED, 'cancelled_at' => $sub->ends_at])->save();
                        $this->subscriptions->record($agency, $sub, 'cancelled', $sub->plan);
                        $this->notifier->send($agency, 'subscription.ended', 'Your subscription has ended', ["{$agency->name}'s {$sub->plan->name} plan has ended as requested. Your records are kept; choose a plan to continue."]);
                        $counts['cancelled']++;
                    } elseif ($sub->status === AgencySubscription::STATUS_TRIALING) {
                        $sub->forceFill(['status' => AgencySubscription::STATUS_EXPIRED])->save();
                        $this->subscriptions->record($agency, $sub, 'expired', $sub->plan, ['reason' => 'trial_ended']);
                        $this->notifier->send($agency, 'subscription.trial_ended', 'Your free trial has ended', ["{$agency->name}'s free trial has ended. Choose a plan to keep taking bookings; your records are kept."]);
                        $counts['expired']++;
                    } elseif ($rules['renewal_mode'] === 'automatic' && $sub->auto_renew && in_array($sub->billing_cycle, self::CYCLES, true)) {
                        $this->renewPeriod($agency, null, ['type' => 'system'], $sub);
                        $this->notifier->send($agency, 'subscription.renewed', 'Subscription renewed', ["{$agency->name}'s {$sub->plan->name} plan has been renewed for another {$sub->billing_cycle} period."], (float) $sub->price > 0);
                        $counts['renewed']++;
                    } elseif ($rules['grace_days'] > 0) {
                        $grace = $sub->ends_at->copy()->addDays($rules['grace_days']);
                        $sub->forceFill(['status' => AgencySubscription::STATUS_PAST_DUE, 'grace_ends_at' => $grace])->save();
                        $this->subscriptions->record($agency, $sub, 'past_due', $sub->plan, ['grace_ends_at' => $grace->toIso8601String()]);
                        $this->notifier->send($agency, 'subscription.past_due', 'Your subscription period has ended', [
                            "{$agency->name}'s {$sub->plan->name} plan period ended on {$sub->ends_at->toFormattedDateString()} and has not been renewed.",
                            "Everything keeps working until {$grace->toFormattedDateString()}. Request a renewal from your subscription page before then.",
                        ]);
                        $counts['past_due']++;
                    } else {
                        $this->expire($sub);
                        $counts['expired']++;
                    }
                });
            }

            foreach (AgencySubscription::query()->where('status', AgencySubscription::STATUS_PAST_DUE)->where('grace_ends_at', '<=', $now)->with(['plan', 'agency'])->get() as $sub) {
                $this->expire($sub);
                $counts['expired']++;
            }

            $until = $now->copy()->addDays($rules['reminder_days']);
            $soon = AgencySubscription::query()->whereIn('status', [AgencySubscription::STATUS_TRIALING, AgencySubscription::STATUS_ACTIVE])
                ->whereNull('renewal_reminded_at')->whereNull('cancel_requested_at')->whereNotNull('ends_at')
                ->where('ends_at', '>', $now)->where('ends_at', '<=', $until)->with(['plan', 'agency'])->get();
            foreach ($soon as $sub) {
                $automatic = $rules['renewal_mode'] === 'automatic' && $sub->auto_renew && $sub->status !== AgencySubscription::STATUS_TRIALING;
                $line = match (true) {
                    $sub->status === AgencySubscription::STATUS_TRIALING => "{$sub->agency->name}'s free trial ends on {$sub->ends_at->toFormattedDateString()}. Choose a plan to keep taking bookings after that.",
                    $automatic => "{$sub->agency->name}'s {$sub->plan->name} plan renews on {$sub->ends_at->toFormattedDateString()}.",
                    default => "{$sub->agency->name}'s {$sub->plan->name} plan ends on {$sub->ends_at->toFormattedDateString()}. Request a renewal from your subscription page to continue.",
                };
                $this->notifier->send($sub->agency, 'subscription.reminder', $sub->status === AgencySubscription::STATUS_TRIALING ? 'Your free trial ends soon' : 'Your subscription period ends soon', [$line]);
                $sub->forceFill(['renewal_reminded_at' => now()])->save();
                $counts['reminded']++;
            }

            return $counts;
        });
    }

    // ── Internals ─────────────────────────────────────────────────

    /** Extends the usable (or past-due) subscription by one cycle from where it ended. */
    private function renewPeriod(Agency $agency, ?string $cycle, array $actor, ?AgencySubscription $ended = null): AgencySubscription
    {
        $sub = $ended ?? $this->lockCurrent($agency) ?? throw ApiException::conflict('The subscription has lapsed; choose a plan to start a new one.', 'subscription_inactive');
        if ($sub->plan->isTrial()) {
            throw ApiException::conflict('A trial is not renewed; choose a plan instead.', 'renewal_not_applicable');
        }
        if ($sub->ends_at === null) {
            throw ApiException::conflict('This subscription has no end date, so it does not need renewing.', 'renewal_not_applicable');
        }
        $cycle ??= in_array($sub->billing_cycle, self::CYCLES, true) ? $sub->billing_cycle : 'monthly';
        $from = $sub->ends_at->copy();
        $to = $cycle === 'annual' ? $from->copy()->addYear() : $from->copy()->addMonth();
        $this->context->withoutTenancy(fn () => $sub->forceFill([
            'status' => AgencySubscription::STATUS_ACTIVE, 'billing_cycle' => $cycle, 'price' => $sub->plan->priceFor($cycle), 'currency' => $sub->plan->currency, 'ends_at' => $to,
            'grace_ends_at' => null, 'renewal_reminded_at' => null, 'cancel_requested_at' => null, 'auto_renew' => true,
        ])->save());
        $this->subscriptions->record($agency, $sub, 'renewed', $sub->plan, ['billing_cycle' => $cycle, 'price' => (string) $sub->price, 'currency' => $sub->currency, 'from' => $from->toIso8601String(), 'ends_at' => $to->toIso8601String()], $actor);

        return $sub;
    }

    private function expire(AgencySubscription $sub): void
    {
        $sub->forceFill(['status' => AgencySubscription::STATUS_EXPIRED])->save();
        $this->subscriptions->record($sub->agency, $sub, 'expired', $sub->plan);
        $this->notifier->send($sub->agency, 'subscription.expired', 'Your subscription has expired', [
            "{$sub->agency->name}'s {$sub->plan->name} plan has expired. New bookings, staff and uploads are paused until a plan is active again; your records are kept.",
        ]);
    }

    /** The agency's usable subscription row, locked for the rest of the transaction. */
    private function lockCurrent(Agency $agency): ?AgencySubscription
    {
        $current = $this->subscriptions->current($agency);
        if (! $current?->isUsable()) {
            return null;
        }

        return $this->context->withoutTenancy(fn () => AgencySubscription::query()->with('plan')->lockForUpdate()->find($current->getKey()));
    }

    private function assertNoOpenChange(Agency $agency): void
    {
        if ($this->openChange($agency)) {
            throw ApiException::conflict('A plan change is already waiting. Withdraw it first to ask for another.', 'change_pending');
        }
    }

    private function assertFits(Agency $agency, SubscriptionPlan $plan): void
    {
        $conflicts = $this->usage->conflicts($agency, $plan);
        if ($conflicts) {
            throw new ApiException("The agency does not fit the {$plan->name} plan yet.", 'plan_change_blocked', 422, ['conflicts' => $conflicts]);
        }
    }

    private function withdrawOpen(Agency $agency, string $note, ?string $kind = null): void
    {
        $this->context->withoutTenancy(fn () => SubscriptionChange::query()->where('agency_id', $agency->getKey())->whereIn('status', SubscriptionChange::OPEN)
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->update(['status' => SubscriptionChange::WITHDRAWN, 'decided_at' => now(), 'decision_note' => $note]));
    }

    private function money(string $amount, string $currency): string
    {
        return $currency.' '.number_format((float) $amount, 2);
    }
}
