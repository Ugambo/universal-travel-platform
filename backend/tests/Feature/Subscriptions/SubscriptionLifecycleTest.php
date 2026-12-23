<?php

namespace Tests\Feature\Subscriptions;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Identity\Services\PermissionRegistrar;
use App\Modules\Media\Models\Media;
use App\Modules\Platform\Models\AgencySubscription;
use App\Modules\Platform\Notifications\SubscriptionMessage;
use App\Modules\Platform\Services\SubscriptionLifecycle;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    private const DUFFEL_TEST = 'duffel_test_0000000000000000000000000abcd';

    private function agencyOn(string $slug, string $plan, string $cycle = 'monthly'): Agency
    {
        $services = $plan === 'starter' ? ['services' => ['tour_packages', 'visa_assistance', 'travel_consultation']] : [];

        return $this->createAgency($slug, ['plan_key' => $plan, 'billing_cycle' => $cycle] + $services);
    }

    private function owner(Agency $agency): static
    {
        return $this->asStaffOf($this->ownerOf($agency), $agency);
    }

    private function process(): array
    {
        return app(SubscriptionLifecycle::class)->process();
    }

    private function subscription(Agency $agency): AgencySubscription
    {
        return $this->tenant()->withoutTenancy(fn () => AgencySubscription::query()->where('agency_id', $agency->id)->latest('id')->firstOrFail());
    }

    /** @return list<string> */
    private function mailSubjects(Agency $agency): array
    {
        return collect(Notification::sentNotifications()[AnonymousNotifiable::class] ?? [])
            ->flatMap(fn ($byClass) => $byClass[SubscriptionMessage::class] ?? [])
            ->filter(fn ($sent) => $sent['notifiable']->routes['mail'] === $agency->email)
            ->map(fn ($sent) => $sent['notification']->subject)->values()->all();
    }

    public function test_agency_sees_usage_and_plan_options_under_the_rules(): void
    {
        $agency = $this->agencyOn('alpha-travel', 'professional');
        $other = $this->agencyOn('beta-tours', 'starter');

        $res = $this->owner($agency)->getJson('/api/v1/agency/subscription')->assertOk()
            ->assertJsonPath('data.subscription.plan.key', 'professional')
            ->assertJsonPath('data.subscription.plan.features', ['online_payments' => true, 'integrations' => true])
            ->assertJsonPath('data.usage.staff', ['used' => 1, 'limit' => 20])
            ->assertJsonPath('data.usage.bookings_this_month.used', 0)
            ->assertJsonPath('data.open_change', null)
            ->assertJsonPath('data.history.0.event', 'started');
        $options = collect($res->json('data.options'))->keyBy('plan.key');
        $this->assertFalse($options->has('free_trial'));
        $this->assertFalse($options->has('custom'));
        $this->assertSame(['kind' => 'downgrade', 'mode' => 'period_end', 'price' => '25000.00'], $options['starter']['cycles']['monthly']);
        $this->assertSame(['kind' => 'upgrade', 'mode' => 'request', 'price' => '200000.00'], $options['enterprise']['cycles']['monthly']);
        $this->assertNull($options['professional']['cycles']['monthly']);
        $this->assertSame('change', $options['professional']['cycles']['annual']['kind']);
        // Starter excludes flights and hotels, which the agency has switched on.
        $this->assertEqualsCanonicalizing(['flights', 'hotels'], collect($options['starter']['conflicts'])->where('code', 'service')->pluck('key')->all());

        $this->asStaffOf($this->staffWithRole($agency, 'agency_admin'), $agency)->getJson('/api/v1/agency/subscription')->assertForbidden();
        $this->owner($other)->getJson('/api/v1/agency/subscription')->assertOk()->assertJsonPath('data.subscription.plan.key', 'starter')->assertJsonCount(1, 'data.history');
    }

    public function test_upgrades_wait_for_platform_approval_and_can_be_withdrawn_or_declined(): void
    {
        $agency = $this->agencyOn('alpha-travel', 'professional');
        $admin = $this->platformAdmin();

        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'free_trial', 'billing_cycle' => 'monthly'])
            ->assertUnprocessable()->assertJsonPath('code', 'plan_unavailable');
        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'professional', 'billing_cycle' => 'monthly'])
            ->assertConflict()->assertJsonPath('code', 'plan_unchanged');

        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'enterprise', 'billing_cycle' => 'monthly', 'note' => 'Adding branches'])
            ->assertOk()->assertJsonPath('data.open_change.status', 'pending')->assertJsonPath('data.open_change.kind', 'upgrade')
            ->assertJsonPath('data.subscription.plan.key', 'professional');
        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'starter', 'billing_cycle' => 'monthly'])
            ->assertConflict()->assertJsonPath('code', 'change_pending');
        $this->owner($agency)->deleteJson('/api/v1/agency/subscription/change')->assertOk()->assertJsonPath('data.open_change', null);
        $this->owner($agency)->deleteJson('/api/v1/agency/subscription/change')->assertNotFound();

        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'enterprise', 'billing_cycle' => 'annual'])->assertOk();
        $list = $this->actingAs($admin)->getJson('/api/v1/admin/subscription-changes')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.agency.name', 'Alpha Travel')
            ->assertJsonPath('data.0.to_plan.price', '2000000.00')->assertJsonPath('data.0.requested_by.email', 'owner@alpha-travel.test');
        $id = $list->json('data.0.id');

        $this->actingAs($this->platformAdmin('platform_support'))->postJson("/api/v1/admin/subscription-changes/{$id}/approve")->assertForbidden();
        $this->actingAs($admin)->postJson("/api/v1/admin/subscription-changes/{$id}/approve", ['note' => 'Invoice INV-1 paid'])->assertOk()->assertJsonPath('data.status', 'applied');
        $this->actingAs($admin)->postJson("/api/v1/admin/subscription-changes/{$id}/approve")->assertConflict()->assertJsonPath('code', 'change_not_pending');

        $sub = $this->subscription($agency);
        $this->assertSame('annual', $sub->billing_cycle);
        $this->assertSame('2000000.00', $sub->price);
        $this->owner($agency)->getJson('/api/v1/agency/subscription')->assertOk()
            ->assertJsonPath('data.subscription.plan.key', 'enterprise')
            ->assertJsonPath('data.history.0.event', 'plan_changed')
            ->assertJsonPath('data.history.0.actor', 'Platform');
        $this->assertContains('Your plan is now Enterprise', $this->mailSubjects($agency));
        $this->assertDatabaseHas('audit_logs', ['action' => 'platform.subscription.change_approved', 'agency_id' => $agency->id]);

        // Declining needs a reason and leaves the plan in place.
        $this->actingAs($admin)->putJson('/api/v1/admin/subscription-rules', ['downgrade_mode' => 'request'])->assertOk()->assertJsonPath('data.downgrade_mode', 'request');
        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'professional', 'billing_cycle' => 'annual'])->assertOk()->assertJsonPath('data.open_change.kind', 'downgrade');
        $id = $this->actingAs($admin)->getJson('/api/v1/admin/subscription-changes')->json('data.0.id');
        $this->actingAs($admin)->postJson("/api/v1/admin/subscription-changes/{$id}/reject")->assertUnprocessable()->assertJsonValidationErrors(['note']);
        $this->actingAs($admin)->postJson("/api/v1/admin/subscription-changes/{$id}/reject", ['note' => 'Contract runs to March'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->owner($agency)->getJson('/api/v1/agency/subscription')->assertJsonPath('data.subscription.plan.key', 'enterprise')->assertJsonPath('data.open_change', null)->assertJsonPath('data.history.0.event', 'change_rejected');
    }

    public function test_a_downgrade_is_blocked_until_the_agency_fits_and_applies_at_the_period_end(): void
    {
        $agency = $this->agencyOn('alpha-travel', 'professional');
        $this->owner($agency)->putJson('/api/v1/agency/integrations/duffel', ['mode' => 'sandbox', 'is_enabled' => true, 'credentials' => ['access_token' => self::DUFFEL_TEST]])->assertOk();
        $this->owner($agency)->postJson('/api/v1/agency/domains', ['domain' => 'www.alpha.com'])->assertCreated();

        $res = $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'starter', 'billing_cycle' => 'monthly'])
            ->assertUnprocessable()->assertJsonPath('code', 'plan_change_blocked');
        $this->assertEqualsCanonicalizing(['custom_domain', 'service', 'service', 'feature'], array_column($res->json('details.conflicts'), 'code'));

        $domain = $this->owner($agency)->getJson('/api/v1/agency/domains')->collect('data')->firstWhere('type', 'custom');
        $this->owner($agency)->deleteJson("/api/v1/agency/domains/{$domain['id']}")->assertOk();
        $this->owner($agency)->putJson('/api/v1/agency/integrations/duffel', ['is_enabled' => false])->assertOk();
        foreach (['flights', 'hotels'] as $key) {
            $this->owner($agency)->putJson("/api/v1/agency/services/{$key}", ['enabled' => false])->assertOk();
        }

        $endsAt = $this->subscription($agency)->ends_at;
        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'starter', 'billing_cycle' => 'monthly'])
            ->assertOk()->assertJsonPath('data.open_change.status', 'scheduled')->assertJsonPath('data.subscription.plan.key', 'professional');
        $this->assertSame(0, $this->process()['applied']);

        $this->travelTo($endsAt->copy()->addMinute());
        $this->assertSame(1, $this->process()['applied']);
        $sub = $this->subscription($agency);
        $this->assertSame('starter', $sub->plan->key);
        $this->assertSame('25000.00', $sub->price);
        $this->owner($agency)->getJson('/api/v1/agency/subscription')->assertJsonPath('data.subscription.status', 'active')->assertJsonPath('data.open_change', null);
    }

    public function test_the_platform_can_let_changes_apply_immediately(): void
    {
        $agency = $this->createAgency('alpha-travel'); // free trial
        $this->actingAs($this->platformAdmin())->putJson('/api/v1/admin/subscription-rules', ['upgrade_mode' => 'immediate'])->assertOk();

        $this->owner($agency)->getJson('/api/v1/agency/subscription')->assertJsonPath('data.subscription.status', 'trialing');
        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'professional', 'billing_cycle' => 'monthly'])
            ->assertOk()->assertJsonPath('message', 'Your plan is now Professional.')
            ->assertJsonPath('data.subscription.status', 'active')->assertJsonPath('data.subscription.price', '70000.00');
        $mail = collect(Notification::sentNotifications()[AnonymousNotifiable::class])->flatMap(fn ($c) => $c[SubscriptionMessage::class] ?? [])->last()['notification'];
        $this->assertStringContainsString('not collected through the platform', implode(' ', $mail->lines));
    }

    public function test_cancellation_follows_the_rules_and_takes_effect_at_the_period_end(): void
    {
        $agency = $this->agencyOn('alpha-travel', 'starter');
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->putJson('/api/v1/admin/subscription-rules', ['allow_cancel' => false])->assertOk();
        $this->owner($agency)->postJson('/api/v1/agency/subscription/cancel')->assertForbidden()->assertJsonPath('code', 'cancel_not_allowed');
        $this->actingAs($admin)->putJson('/api/v1/admin/subscription-rules', ['allow_cancel' => true])->assertOk();

        $this->owner($agency)->postJson('/api/v1/agency/subscription/cancel', ['reason' => 'Closing for the season'])->assertOk()
            ->assertJsonPath('data.subscription.status', 'active');
        $this->owner($agency)->postJson('/api/v1/agency/subscription/cancel')->assertConflict()->assertJsonPath('code', 'already_cancelled');
        $this->owner($agency)->postJson('/api/v1/agency/subscription/resume')->assertOk()->assertJsonPath('data.subscription.cancel_requested_at', null);
        $this->owner($agency)->postJson('/api/v1/agency/subscription/cancel')->assertOk();

        $this->travelTo($this->subscription($agency)->ends_at->copy()->addHour());
        $this->assertSame(1, $this->process()['cancelled']);
        $this->owner($agency)->getJson('/api/v1/agency/subscription')->assertOk()->assertJsonPath('data.subscription.status', 'inactive');
        $role = app(PermissionRegistrar::class)->systemRole('booking_officer');
        $this->owner($agency)->postJson('/api/v1/agency/staff', ['name' => 'Eve', 'email' => 'eve@x.test', 'role_id' => $role->id])
            ->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $this->assertContains('Your subscription has ended', $this->mailSubjects($agency));
    }

    public function test_unrenewed_periods_get_a_grace_period_and_renewals_extend_from_the_period_end(): void
    {
        $agency = $this->agencyOn('alpha-travel', 'starter');
        $admin = $this->platformAdmin();
        $endsAt = $this->subscription($agency)->ends_at->copy();

        $this->travelTo($endsAt->copy()->subDays(10));
        $this->assertSame(1, $this->process()['reminded']);
        $this->assertSame(0, $this->process()['reminded']);
        $this->assertContains('Your subscription period ends soon', $this->mailSubjects($agency));

        $this->travelTo($endsAt->copy()->addDay());
        $this->assertSame(1, $this->process()['past_due']);
        $this->owner($agency)->getJson('/api/v1/agency/subscription')->assertJsonPath('data.subscription.status', 'past_due')
            ->assertJsonPath('data.subscription.grace_ends_at', $endsAt->copy()->addDays(7)->toIso8601String());

        $this->owner($agency)->postJson('/api/v1/agency/subscription/renewal', ['note' => 'Paid by transfer'])->assertOk()->assertJsonPath('data.open_change.kind', 'renewal');
        $id = $this->actingAs($admin)->getJson('/api/v1/admin/subscription-changes')->json('data.0.id');
        $this->actingAs($admin)->postJson("/api/v1/admin/subscription-changes/{$id}/approve")->assertOk();
        $sub = $this->subscription($agency);
        $this->assertSame('active', $sub->status);
        $this->assertTrue($sub->ends_at->equalTo($endsAt->copy()->addMonth()));
        $this->assertNull($sub->grace_ends_at);

        // Not renewed again: grace, then expiry.
        $this->travelTo($sub->ends_at->copy()->addHour());
        $this->process();
        $this->travelTo($sub->ends_at->copy()->addDays(8));
        $this->assertSame(1, $this->process()['expired']);
        $this->owner($agency)->getJson('/api/v1/agency/subscription')->assertJsonPath('data.subscription.status', 'inactive');
        $this->actingAs($admin)->postJson("/api/v1/admin/agencies/{$agency->uuid}/subscription/renew")->assertConflict()->assertJsonPath('code', 'subscription_inactive');
    }

    public function test_trials_expire_and_automatic_renewal_can_be_switched_on(): void
    {
        $trial = $this->createAgency('alpha-travel');
        $paid = $this->agencyOn('beta-tours', 'starter');
        $admin = $this->platformAdmin();
        $this->actingAs($admin)->putJson('/api/v1/admin/subscription-rules', ['renewal_mode' => 'automatic'])->assertOk();
        $paidEnds = $this->subscription($paid)->ends_at->copy();

        $this->travelTo($paidEnds->copy()->addHour());
        $counts = $this->process();
        $this->assertSame(1, $counts['expired']); // the 14-day trial
        $this->assertSame(1, $counts['renewed']);
        $this->assertSame('expired', $this->subscription($trial)->status);
        $this->assertContains('Your free trial has ended', $this->mailSubjects($trial));
        $this->assertTrue($this->subscription($paid)->ends_at->equalTo($paidEnds->copy()->addMonth()));
        $this->owner($paid)->getJson('/api/v1/agency/subscription')->assertJsonPath('data.history.0.event', 'renewed')->assertJsonPath('data.history.0.actor', 'Automatic');

        // The platform can renew directly, from the end of the current period.
        $this->actingAs($admin)->postJson("/api/v1/admin/agencies/{$paid->uuid}/subscription/renew", ['billing_cycle' => 'annual'])->assertOk()->assertJsonPath('data.billing_cycle', 'annual');
        $this->assertTrue($this->subscription($paid)->ends_at->equalTo($paidEnds->copy()->addMonth()->addYear()));
    }

    public function test_plan_features_and_storage_are_enforced_on_the_server(): void
    {
        $agency = $this->agencyOn('alpha-travel', 'starter');
        $admin = $this->platformAdmin();

        $this->owner($agency)->putJson('/api/v1/agency/integrations/duffel', ['mode' => 'sandbox', 'is_enabled' => true, 'credentials' => ['access_token' => self::DUFFEL_TEST]])
            ->assertForbidden()->assertJsonPath('code', 'plan_limit_feature')->assertJsonPath('details.feature', 'integrations');

        $starter = $this->actingAs($admin)->getJson('/api/v1/admin/plans')->assertOk()->assertJsonPath('meta.features.0.key', 'online_payments')->collect('data')->firstWhere('key', 'starter');
        $this->actingAs($admin)->putJson("/api/v1/admin/plans/{$starter['id']}", ['features' => ['reports' => true]])->assertUnprocessable()->assertJsonValidationErrors(['features']);
        $this->actingAs($admin)->putJson("/api/v1/admin/plans/{$starter['id']}", ['features' => ['online_payments' => false], 'storage_mb' => 1])
            ->assertOk()->assertJsonPath('data.features', ['online_payments' => false, 'integrations' => false]);
        $this->owner($agency)->putJson('/api/v1/agency/payment-gateways/paystack', ['mode' => 'test', 'secret_key' => 'sk_test_'.'paystack0000000000001234', 'is_enabled' => true])
            ->assertForbidden()->assertJsonPath('code', 'plan_limit_feature');

        Storage::fake('public');
        $this->tenant()->runAs($agency, fn () => (new Media)->forceFill(['agency_id' => $agency->id, 'uuid' => 'm-1', 'collection' => 'catalogue', 'disk' => 'public', 'path' => 'x.jpg', 'visibility' => 'public', 'original_name' => 'x.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1048000])->save());
        $this->owner($agency)->post('/api/v1/agency/media', ['file' => UploadedFile::fake()->image('beach.jpg', 400, 300)], ['Accept' => 'application/json'])
            ->assertForbidden()->assertJsonPath('code', 'plan_limit_storage');
        $usage = $this->owner($agency)->getJson('/api/v1/agency/subscription')->json('data.usage.storage_mb');
        $this->assertEquals(['used' => 1.0, 'limit' => 1], $usage);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_platform_plan_changes_respect_conflicts_unless_forced(): void
    {
        $agency = $this->agencyOn('alpha-travel', 'professional');
        $admin = $this->platformAdmin();
        $url = "/api/v1/admin/agencies/{$agency->uuid}/subscription";

        $this->actingAs($admin)->putJson($url, ['plan_key' => 'starter', 'billing_cycle' => 'monthly'])->assertUnprocessable()->assertJsonPath('code', 'plan_change_blocked');
        $this->actingAs($admin)->putJson($url, ['plan_key' => 'starter', 'billing_cycle' => 'monthly', 'force' => true])->assertOk()->assertJsonPath('data.plan.key', 'starter');
        $this->assertDatabaseHas('audit_logs', ['action' => 'agency.subscription.changed', 'agency_id' => $agency->id]);

        $detail = $this->actingAs($admin)->getJson("/api/v1/admin/agencies/{$agency->uuid}")->assertOk()
            ->assertJsonPath('data.usage.staff.limit', 5)->assertJsonPath('data.subscription_history.0.event', 'plan_changed');
        $this->assertSame($admin->name, $detail->json('data.subscription_history.0.actor'));

        $this->actingAs($admin)->postJson("{$url}/cancel", ['reason' => 'Fraud', 'immediately' => true])->assertOk()->assertJsonPath('data.status', 'inactive');
        // With no plan, any choice is a new subscription the platform confirms.
        $this->owner($agency)->postJson('/api/v1/agency/subscription/change', ['plan_key' => 'professional', 'billing_cycle' => 'monthly'])
            ->assertOk()->assertJsonPath('data.open_change.kind', 'upgrade')->assertJsonPath('data.open_change.status', 'pending');
    }
}
