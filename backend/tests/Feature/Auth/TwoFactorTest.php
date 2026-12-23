<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Http\Controllers\TwoFactorController;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Identity\Services\PermissionRegistrar;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    private function totp(): Google2FA
    {
        return new Google2FA;
    }

    /** A code for the given time step (default: the current one). */
    private function code(string $secret, int $stepOffset = 0): string
    {
        return $this->totp()->oathTotp($secret, $this->totp()->getTimestamp() + $stepOffset);
    }

    /** Sets up and confirms two-step sign-in through the API. @return array{secret: string, codes: list<string>} */
    private function enableFor(User $user): array
    {
        $secret = $this->actingAs($user->fresh())->postJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD])
            ->assertOk()->json('data.secret');
        $codes = $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => $this->code($secret)])
            ->assertOk()->json('data.recovery_codes');
        $this->app['auth']->forgetGuards();

        return ['secret' => $secret, 'codes' => $codes];
    }

    /** Fresh browser state: no session, no signed-in user. */
    private function signOut(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    /** Requests from the SPA carry its origin, which gives them a session (Sanctum stateful). */
    private const SPA = ['Referer' => 'http://localhost/login'];

    private function login(string $email): TestResponse
    {
        return $this->withHeaders(self::SPA)->postJson('/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD, 'portal' => 'staff']);
    }

    private function challenge(array $body): TestResponse
    {
        return $this->withHeaders(self::SPA)->postJson('/api/v1/auth/two-factor-challenge', $body);
    }

    public function test_setup_needs_the_password_and_a_working_code_and_stores_the_secret_encrypted(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);

        $this->actingAs($owner->fresh())->postJson('/api/v1/auth/two-factor', ['current_password' => 'wrong-pass-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $start = $this->actingAs($owner->fresh())->postJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD])->assertOk();
        $secret = $start->json('data.secret');
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertStringStartsWith('otpauth://totp/', $start->json('data.otpauth_url'));
        $this->assertStringContainsString('<svg', $start->json('data.qr_svg'));
        $this->getJson('/api/v1/auth/two-factor')->assertJsonPath('data.enabled', false)->assertJsonPath('data.pending_setup', true);

        $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => '000000'])->assertUnprocessable()->assertJsonPath('code', 'invalid_two_factor_code');

        $codes = $this->actingAs($owner->fresh())->postJson('/api/v1/auth/two-factor/confirm', ['code' => $this->code($secret)])
            ->assertOk()->assertJsonPath('data.status.enabled', true)->json('data.recovery_codes');
        $this->assertCount(8, $codes);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{5}-[a-z0-9]{5}$/', $codes[0]);

        $raw = DB::table('users')->where('id', $owner->id)->first();
        $this->assertStringNotContainsString($secret, (string) $raw->two_factor_secret);
        $this->assertStringNotContainsString($codes[0], (string) $raw->two_factor_recovery_codes);
        $me = $this->actingAs($owner->fresh())->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.two_factor.enabled', true);
        $this->assertStringNotContainsString($secret, $me->getContent());
        $this->assertTrue(AuditLog::query()->where('action', 'auth.two_factor_enabled')->where('user_id', $owner->id)->exists());

        $this->actingAs($owner->fresh())->postJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD])->assertStatus(409);
    }

    public function test_sign_in_waits_for_a_code_and_a_used_code_cannot_be_replayed(): void
    {
        $agency = $this->createAgency('alpha-travel');
        ['secret' => $secret] = $this->enableFor($this->ownerOf($agency));

        $this->login('owner@alpha-travel.test')->assertOk()->assertJsonPath('data.two_factor_required', true)->assertJsonMissingPath('data.user');
        $this->assertGuest('web');
        $this->withHeaders(self::SPA)->getJson('/api/v1/auth/me')->assertUnauthorized();

        // The code used to confirm the setup was accepted already: it cannot sign in.
        $this->challenge(['code' => $this->code($secret)])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertGuest('web');

        $next = $this->code($secret, 1);
        $this->challenge(['code' => $next])->assertOk()->assertJsonPath('data.user.email', 'owner@alpha-travel.test');
        $this->withHeaders(self::SPA)->getJson('/api/v1/auth/me')->assertOk();
        $this->assertTrue(AuditLog::query()->where('action', 'auth.login')->where('context->two_factor', 'app')->exists());

        // Same code, new sign-in: refused.
        $this->withHeaders(self::SPA)->postJson('/api/v1/auth/logout')->assertOk();
        $this->signOut();
        $this->login('owner@alpha-travel.test')->assertJsonPath('data.two_factor_required', true);
        $this->challenge(['code' => $next])->assertUnprocessable();
        $this->assertGuest('web');
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $agency = $this->createAgency('alpha-travel');
        ['codes' => $codes] = $this->enableFor($this->ownerOf($agency));

        $this->login('owner@alpha-travel.test');
        $this->challenge(['recovery_code' => strtoupper($codes[0])])
            ->assertOk()->assertJsonPath('message', 'Signed in with a recovery code. 7 left.');

        $this->withHeaders(self::SPA)->postJson('/api/v1/auth/logout');
        $this->signOut();
        $this->login('owner@alpha-travel.test');
        $this->challenge(['recovery_code' => $codes[0]])->assertUnprocessable()->assertJsonValidationErrors('recovery_code');
        $this->assertGuest('web');
    }

    public function test_too_many_wrong_codes_or_waiting_too_long_asks_for_the_password_again(): void
    {
        $agency = $this->createAgency('alpha-travel');
        ['secret' => $secret] = $this->enableFor($this->ownerOf($agency));

        $this->challenge(['code' => '123456'])->assertStatus(409)->assertJsonPath('code', 'two_factor_expired');

        $this->login('owner@alpha-travel.test');
        for ($i = 1; $i < TwoFactorController::MAX_ATTEMPTS; $i++) {
            $this->challenge(['code' => '000000'])->assertUnprocessable();
        }
        $this->challenge(['code' => '000000'])->assertStatus(409)->assertJsonPath('code', 'two_factor_expired');
        $this->challenge(['code' => $this->code($secret, 1)])->assertStatus(409);
        $this->assertGuest('web');
        $this->assertSame(TwoFactorController::MAX_ATTEMPTS, AuditLog::query()->where('action', 'auth.two_factor_failed')->count());

        $this->login('owner@alpha-travel.test');
        $this->travel(TwoFactorController::PENDING_MINUTES + 1)->minutes();
        $this->challenge(['code' => $this->code($secret, 1)])->assertStatus(409);
        $this->assertGuest('web');
    }

    public function test_turning_it_off_and_new_recovery_codes_need_the_password(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);
        ['codes' => $old] = $this->enableFor($owner);

        $this->actingAs($owner->fresh())->postJson('/api/v1/auth/two-factor/recovery-codes', ['current_password' => 'wrong-pass-1'])->assertUnprocessable();
        $new = $this->actingAs($owner->fresh())->postJson('/api/v1/auth/two-factor/recovery-codes', ['current_password' => self::PASSWORD])->assertOk()->json('data.recovery_codes');
        $this->assertCount(8, $new);
        $this->assertEmpty(array_intersect($old, $new));

        $this->actingAs($owner->fresh())->deleteJson('/api/v1/auth/two-factor', ['current_password' => 'wrong-pass-1'])->assertUnprocessable();
        $this->actingAs($owner->fresh())->deleteJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD])->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertNull($owner->fresh()->two_factor_secret);
        $this->assertTrue(AuditLog::query()->where('action', 'auth.two_factor_disabled')->exists());

        $this->signOut();
        $this->login('owner@alpha-travel.test')->assertOk()->assertJsonPath('data.user.email', 'owner@alpha-travel.test');
    }

    public function test_customers_cannot_use_it(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $customer = User::factory()->customerOf($agency->getKey())->create(['password' => self::PASSWORD]);

        $this->actingAs($customer)->postJson('/api/v1/auth/two-factor', ['current_password' => self::PASSWORD])
            ->assertForbidden()->assertJsonPath('code', 'two_factor_not_available');
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.two_factor', null);
    }

    public function test_an_agency_can_require_it_for_all_staff(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);
        $agent = $this->staffWithRole($agency, 'booking_officer');

        // The person switching it on must have it themselves, or they would lock themselves out.
        $this->asStaffOf($owner->fresh(), $agency)->putJson('/api/v1/agency/security', ['require_two_factor' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('require_two_factor');

        $this->enableFor($owner);
        $this->asStaffOf($owner->fresh(), $agency)->putJson('/api/v1/agency/security', ['require_two_factor' => true])->assertOk();
        $this->assertTrue($agency->fresh()->require_two_factor);
        $this->asStaffOf($owner->fresh(), $agency)->getJson('/api/v1/agency/bookings')->assertOk();

        $this->signOut();
        $this->asStaffOf($agent->fresh(), $agency)->getJson('/api/v1/agency/bookings')
            ->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        // The setup itself is reachable, and the session tells the console to show the setup screen.
        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.memberships.0.agency.require_two_factor', true)
            ->assertJsonPath('data.two_factor.enabled', false);

        $this->signOut();
        $this->enableFor($agent);
        $this->asStaffOf($agent->fresh(), $agency)->getJson('/api/v1/agency/bookings')->assertOk();
    }

    public function test_a_manager_can_reset_it_only_for_staff_who_work_for_no_other_agency(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $other = $this->createAgency('beta-tours');
        $owner = $this->ownerOf($agency);
        $agent = $this->staffWithRole($agency, 'booking_officer');
        $shared = $this->staffWithRole($agency, 'booking_officer', 'shared@example.test');
        AgencyMembership::query()->create(['agency_id' => $other->getKey(), 'user_id' => $shared->getKey(),
            'role_id' => app(PermissionRegistrar::class)->systemRole('booking_officer')->getKey(), 'status' => 'active', 'joined_at' => now()]);
        foreach ([$owner, $agent, $shared] as $u) {
            $this->enableFor($u);
            $this->signOut();
        }
        $membership = fn (User $u) => AgencyMembership::query()->where('agency_id', $agency->getKey())->where('user_id', $u->getKey())->value('id');

        $this->asStaffOf($owner->fresh(), $agency)->getJson('/api/v1/agency/staff')->assertOk()
            ->assertJsonPath('data.0.user.two_factor_enabled', true);
        $this->deleteJson("/api/v1/agency/staff/{$membership($owner)}/two-factor")->assertForbidden()->assertJsonPath('code', 'self_modification');
        $this->deleteJson("/api/v1/agency/staff/{$membership($shared)}/two-factor")->assertForbidden()->assertJsonPath('code', 'shared_account');
        $this->assertTrue($shared->fresh()->hasTwoFactorEnabled());

        $this->deleteJson("/api/v1/agency/staff/{$membership($agent)}/two-factor")->assertOk();
        $this->assertFalse($agent->fresh()->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::query()->where('action', 'auth.two_factor_reset')->where('user_id', $owner->id)->exists());

        // A booking agent cannot reset anyone.
        $this->signOut();
        $this->asStaffOf($agent->fresh(), $agency)->deleteJson("/api/v1/agency/staff/{$membership($owner)}/two-factor")->assertForbidden();
    }

    public function test_platform_can_require_it_for_administrators_and_reset_another_administrator(): void
    {
        $admin = $this->platformAdmin();
        $colleague = $this->platformAdmin();
        foreach ([$admin, $colleague] as $u) {
            $u->forceFill(['password' => self::PASSWORD])->save();
        }

        $this->actingAs($admin->fresh())->putJson('/api/v1/admin/settings', ['general' => ['require_admin_two_factor' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors('general.require_admin_two_factor');

        $this->enableFor($admin);
        $this->actingAs($admin->fresh())->putJson('/api/v1/admin/settings', ['general' => ['require_admin_two_factor' => true]])->assertOk();

        $this->signOut();
        $this->actingAs($colleague->fresh())->getJson('/api/v1/admin/agencies')->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.two_factor.required_by_platform', true);

        $this->signOut();
        $this->enableFor($colleague);
        $this->actingAs($admin->fresh())->deleteJson("/api/v1/admin/users/{$admin->id}/two-factor")->assertForbidden();
        $this->deleteJson("/api/v1/admin/users/{$colleague->id}/two-factor")->assertOk()->assertJsonPath('data.two_factor_enabled', false);
        $this->assertFalse($colleague->fresh()->hasTwoFactorEnabled());
    }

    public function test_the_server_command_resets_it_and_records_it(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $this->enableFor($this->ownerOf($agency));

        $this->artisan('users:reset-two-factor', ['email' => 'nobody@example.test', '--force' => true])->assertFailed();
        $this->artisan('users:reset-two-factor', ['email' => 'OWNER@alpha-travel.test', '--force' => true])->assertSuccessful();
        $this->assertFalse($this->ownerOf($agency)->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::query()->where('action', 'auth.two_factor_reset')->where('context->by', 'server')->exists());
    }

    public function test_agency_admin_view_shows_the_requirement(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $agency->forceFill(['require_two_factor' => false])->save();
        $this->asStaffOf($this->ownerOf($agency), $agency)->getJson('/api/v1/agency/context')->assertOk()->assertJsonPath('data.agency.require_two_factor', false);
    }
}
