<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Agencies\Models\AgencyDomain;
use App\Modules\Agencies\Services\DnsTxtLookup;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Notifications\AccountInvitation;
use App\Modules\Platform\Jobs\SendAnnouncementEmails;
use App\Modules\Platform\Models\PlatformAnnouncement;
use App\Modules\Platform\Notifications\PlatformMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlatformConsoleTest extends TestCase
{
    /** Switches the signed-in user cleanly between requests. */
    private function as(User $user): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    public function test_platform_settings_and_branding_are_saved_audited_and_published_to_the_central_site(): void
    {
        Storage::fake('public');
        $admin = $this->platformAdmin();

        $this->as($this->platformAdmin('platform_support'))->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->as($admin)->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.general.allow_agency_self_registration', true)
            ->assertJsonPath('data.payment_gateways.paystack', true)->assertJsonPath('data.payment_gateways.stripe', true)->assertJsonPath('data.payment_gateways.flutterwave', true);

        $this->as($admin)->putJson('/api/v1/admin/settings', [
            'general' => ['name' => 'Bridge Travel Cloud', 'support_email' => 'not-an-email', 'default_currency' => 'XYZ'],
            'branding' => ['primary_color' => 'blue', 'logo_url' => 'http://insecure.example/logo.png'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['general.support_email', 'general.default_currency', 'branding.primary_color', 'branding.logo_url']);

        $this->as($admin)->putJson('/api/v1/admin/settings', [
            'general' => ['name' => 'Bridge Travel Cloud', 'support_email' => 'help@platform.test', 'default_currency' => 'NGN', 'default_timezone' => 'Africa/Lagos', 'allow_agency_self_registration' => false],
            'branding' => ['primary_color' => '#0F4C81'],
        ])->assertOk()->assertJsonPath('data.general.name', 'Bridge Travel Cloud')->assertJsonPath('data.branding.primary_color', '#0F4C81');

        $logo = $this->as($admin)->post('/api/v1/admin/settings/branding', ['slot' => 'logo', 'file' => UploadedFile::fake()->image('logo.png', 200, 60)], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.url');

        $this->getJson('/api/v1/site')->assertOk()
            ->assertJsonPath('data.platform.name', 'Bridge Travel Cloud')
            ->assertJsonPath('data.platform.self_registration', false)
            ->assertJsonPath('data.platform.branding.logo_url', $logo)
            ->assertJsonPath('data.platform.support.email', 'help@platform.test')
            ->assertJsonPath('data.platform.defaults', ['timezone' => 'Africa/Lagos', 'currency' => 'NGN']);
        $this->postJson('/api/v1/agencies/register', [])->assertForbidden()->assertJsonPath('code', 'registration_closed');

        $log = AuditLog::query()->where('action', 'platform.settings.updated')->oldest('id')->firstOrFail();
        $this->assertSame('Bridge Travel Cloud', $log->new_values['general']['name']);
        $this->assertSame(2, AuditLog::query()->where('action', 'platform.settings.updated')->count());
    }

    public function test_platform_lists_agency_domains_rechecks_and_removes_a_custom_domain(): void
    {
        $agency = $this->createAgency('alpha-travel', ['plan_key' => 'professional']);
        $other = $this->createAgency('beta-tours');
        $records = [];
        $this->app->instance(DnsTxtLookup::class, new class($records) implements DnsTxtLookup
        {
            public function __construct(public array &$records) {}

            public function txtRecords(string $host): array
            {
                return $this->records[$host] ?? [];
            }
        });
        $this->asStaffOf($this->ownerOf($agency), $agency)->postJson('/api/v1/agency/domains', ['domain' => 'www.alpha-travel.com'])->assertCreated();
        $admin = $this->platformAdmin();
        $this->flushHeaders();

        $list = $this->as($this->platformAdmin('platform_support'))->getJson('/api/v1/admin/domains?status=unverified')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.domain', 'www.alpha-travel.com')->assertJsonPath('data.0.agency.uuid', $agency->uuid);
        $id = $list->json('data.0.id');
        $this->as($admin)->getJson('/api/v1/admin/domains?type=subdomain')->assertOk()->assertJsonCount(2, 'data');
        $this->as($this->platformAdmin('platform_support'))->postJson("/api/v1/admin/domains/{$id}/check")->assertForbidden();

        $this->as($admin)->postJson("/api/v1/admin/domains/{$id}/check")->assertOk()->assertJsonPath('data.verified_at', null)
            ->assertJsonPath('data.last_check_error', 'TXT record not found yet. DNS changes can take up to 48 hours.');
        $token = $this->tenant()->withoutTenancy(fn () => AgencyDomain::query()->find($id)->verification_token);
        $records[config('tenancy.verification_record_prefix').'.www.alpha-travel.com'] = ["utp-verify={$token}"];
        $this->as($admin)->postJson("/api/v1/admin/domains/{$id}/check")->assertOk()->assertJsonPath('message', 'Domain verified.');

        $sub = $this->tenant()->withoutTenancy(fn () => AgencyDomain::query()->where('agency_id', $other->id)->value('id'));
        $this->as($admin)->deleteJson("/api/v1/admin/domains/{$sub}", ['reason' => 'x'])->assertUnprocessable()->assertJsonPath('code', 'domain_protected');
        $this->as($admin)->deleteJson("/api/v1/admin/domains/{$id}")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->as($admin)->deleteJson("/api/v1/admin/domains/{$id}", ['reason' => 'Phishing reports'])->assertOk();
        $this->assertNull($this->tenant()->withoutTenancy(fn () => AgencyDomain::query()->find($id)));
        $this->assertTrue(AuditLog::query()->where('action', 'platform.domain.removed')->where('agency_id', $agency->id)->exists());
        Notification::assertSentOnDemand(PlatformMessage::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === $agency->email && str_contains(implode(' ', $n->lines), 'Phishing reports'));
    }

    public function test_platform_administrators_are_invited_and_managed_without_lock_out_or_escalation(): void
    {
        $super = $this->platformAdmin();
        $support = $this->platformAdmin('platform_support');
        $agency = $this->createAgency('alpha-travel');

        $this->as($support)->getJson('/api/v1/admin/users')->assertForbidden();
        $this->as($super)->getJson('/api/v1/admin/users')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.roles.0.key', 'platform_super_admin');

        $this->as($super)->postJson('/api/v1/admin/users', ['name' => 'Taken', 'email' => "OWNER@{$agency->slug}.test", 'role' => 'platform_support'])
            ->assertConflict()->assertJsonPath('code', 'email_taken');
        $this->as($super)->postJson('/api/v1/admin/users', ['name' => 'X', 'email' => 'x@platform.test', 'role' => 'agency_owner'])->assertNotFound();
        $invited = $this->as($super)->postJson('/api/v1/admin/users', ['name' => 'Bola Support', 'email' => 'Bola@Platform.test', 'role' => 'platform_support'])
            ->assertCreated()->assertJsonPath('data.email', 'bola@platform.test')->assertJsonPath('data.invitation_pending', true)->json('data.id');
        $bola = User::query()->findOrFail($invited);
        Notification::assertSentTo($bola, AccountInvitation::class, fn ($n) => str_contains($n->url, '/set-password?') && str_starts_with($n->url, config('platform.frontend_url')));
        $this->as($super)->postJson("/api/v1/admin/users/{$invited}/invitation")->assertOk();

        // Only the last super admin is protected; nobody edits their own access.
        $this->as($super)->putJson("/api/v1/admin/users/{$super->id}", ['status' => 'suspended'])->assertForbidden()->assertJsonPath('code', 'self_modification');
        $other = $this->platformAdmin();
        $this->as($super)->putJson("/api/v1/admin/users/{$other->id}", ['role' => 'platform_support'])->assertOk()->assertJsonPath('data.role.key', 'platform_support');
        $this->as($other->fresh())->getJson('/api/v1/admin/users')->assertForbidden();
        $this->assertSame(1, User::query()->where('type', 'platform')->where('status', 'active')->whereHas('platformRole', fn ($q) => $q->where('key', 'platform_super_admin'))->count());

        // A user-manager without super admin rights cannot grant super admin.
        $role = Role::query()->create(['key' => 'people_admin', 'name' => 'People admin', 'scope' => 'platform', 'is_system' => false]);
        $role->permissions()->sync(Permission::query()->whereIn('key', ['platform.users.manage', 'platform.dashboard.view'])->pluck('id'));
        $people = User::factory()->platform($role->id)->create();
        $this->as($people)->putJson("/api/v1/admin/users/{$invited}", ['role' => 'platform_super_admin'])->assertForbidden()->assertJsonPath('code', 'privilege_escalation');
        $this->as($people)->putJson("/api/v1/admin/users/{$super->id}", ['status' => 'suspended'])->assertForbidden()->assertJsonPath('code', 'privilege_escalation');

        // Suspending signs the person out and keeps them out.
        $this->as($super)->putJson("/api/v1/admin/users/{$invited}", ['status' => 'suspended'])->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->as($bola->fresh())->getJson('/api/v1/admin/overview')->assertForbidden();
        $this->as($super)->postJson("/api/v1/admin/users/{$invited}/invitation")->assertConflict()->assertJsonPath('code', 'user_inactive');
        $this->as($super)->putJson("/api/v1/admin/users/{$this->ownerOf($agency)->id}", ['status' => 'suspended'])->assertNotFound();
        $this->assertTrue(AuditLog::query()->where('action', 'platform.user.updated')->exists());
    }

    public function test_last_active_super_admin_cannot_be_demoted_or_suspended(): void
    {
        $super = $this->platformAdmin();
        // A custom role with every platform permission may manage super admins, but cannot remove the last one.
        $role = Role::query()->create(['key' => 'operations', 'name' => 'Operations', 'scope' => 'platform', 'is_system' => false]);
        $role->permissions()->sync(Permission::query()->where('scope', 'platform')->pluck('id'));
        $ops = User::factory()->platform($role->id)->create();

        $this->as($ops)->putJson("/api/v1/admin/users/{$super->id}", ['role' => 'platform_support'])->assertConflict()->assertJsonPath('code', 'last_super_admin');
        $this->as($ops)->putJson("/api/v1/admin/users/{$super->id}", ['status' => 'suspended'])->assertConflict()->assertJsonPath('code', 'last_super_admin');

        $second = $this->platformAdmin();
        $this->as($ops)->putJson("/api/v1/admin/users/{$super->id}", ['status' => 'suspended'])->assertOk();
        $this->as($ops)->putJson("/api/v1/admin/users/{$second->id}", ['role' => 'platform_support'])->assertConflict()->assertJsonPath('code', 'last_super_admin');
        $this->as($ops)->putJson("/api/v1/admin/users/{$super->id}", ['status' => 'active'])->assertOk();
        $this->as($ops)->putJson("/api/v1/admin/users/{$second->id}", ['role' => 'platform_support'])->assertOk();
    }

    public function test_announcements_reach_targeted_agency_staff_and_are_emailed_once(): void
    {
        Bus::fake([SendAnnouncementEmails::class]);
        $pro = $this->createAgency('alpha-travel', ['plan_key' => 'professional']);
        $starter = $this->createAgency('beta-tours', ['plan_key' => 'starter', 'services' => ['tour_packages']]);
        $admin = $this->platformAdmin();
        $support = $this->platformAdmin('platform_support');

        $this->as($support)->postJson('/api/v1/admin/announcements', ['title' => 'x', 'body' => 'y', 'level' => 'info'])->assertForbidden();
        $this->as($admin)->postJson('/api/v1/admin/announcements', ['title' => 'Maintenance', 'body' => 'x', 'level' => 'loud', 'plan_keys' => ['gold']])
            ->assertUnprocessable()->assertJsonValidationErrors(['level', 'plan_keys.0']);
        $id = $this->as($admin)->postJson('/api/v1/admin/announcements', [
            'title' => 'Scheduled maintenance', 'body' => "The platform is unavailable on Sunday 02:00–03:00 UTC.\n\nBookings are kept.", 'level' => 'warning', 'plan_keys' => ['professional'],
        ])->assertCreated()->assertJsonPath('data.state', 'draft')->json('data.id');

        $this->flushHeaders();
        $staff = $this->asStaffOf($this->staffWithRole($pro, 'booking_officer'), $pro);
        $staff->getJson('/api/v1/agency/announcements')->assertOk()->assertJsonCount(0, 'data');

        $this->flushHeaders();
        $this->as($admin)->postJson("/api/v1/admin/announcements/{$id}/publish", ['send_email' => true])->assertOk()->assertJsonPath('data.state', 'showing');
        $this->as($admin)->postJson("/api/v1/admin/announcements/{$id}/publish")->assertConflict();
        $this->as($admin)->deleteJson("/api/v1/admin/announcements/{$id}")->assertConflict();
        Bus::assertDispatchedTimes(SendAnnouncementEmails::class, 1);

        $this->asStaffOf($this->staffWithRole($pro, 'content_manager'), $pro)->getJson('/api/v1/agency/announcements')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Scheduled maintenance')->assertJsonMissingPath('data.0.plan_keys');
        $this->asStaffOf($this->ownerOf($starter), $starter)->getJson('/api/v1/agency/announcements')->assertOk()->assertJsonCount(0, 'data');

        // The job e-mails each targeted agency once, even if it runs twice.
        $job = new SendAnnouncementEmails($id);
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        $sent = collect(Notification::sentNotifications()[AnonymousNotifiable::class] ?? [])->flatMap(fn ($c) => $c[PlatformMessage::class] ?? [])
            ->map(fn ($s) => $s['notifiable']->routes['mail'])->all();
        $this->assertSame([$pro->email], $sent);
        $this->assertSame(1, PlatformAnnouncement::query()->find($id)->emailed_count);

        $this->flushHeaders();
        $this->as($admin)->postJson("/api/v1/admin/announcements/{$id}/end")->assertOk()->assertJsonPath('data.state', 'ended');
        $this->asStaffOf($this->ownerOf($pro), $pro)->getJson('/api/v1/agency/announcements')->assertOk()->assertJsonCount(0, 'data');
        $this->flushHeaders();
        $this->as($admin)->getJson('/api/v1/admin/announcements')->assertOk()->assertJsonPath('data.0.emailed_count', 1);
    }
}
