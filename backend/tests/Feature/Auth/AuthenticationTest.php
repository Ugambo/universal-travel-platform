<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Identity\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_staff_can_log_in_and_receive_their_memberships(): void
    {
        $agency = $this->createAgency('alpha-travel');

        $this->postJson('/api/v1/auth/login', ['email' => 'owner@alpha-travel.test', 'password' => self::PASSWORD, 'portal' => 'staff'])
            ->assertOk()
            ->assertJsonPath('data.user.type', 'staff')
            ->assertJsonPath('data.memberships.0.agency.uuid', $agency->uuid)
            ->assertJsonPath('data.memberships.0.role.key', 'agency_owner')
            ->assertJsonPath('data.platform_permissions', []);

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.user.email', 'owner@alpha-travel.test');
    }

    public function test_every_agency_host_is_a_first_party_spa_origin_for_itself_only(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $host = $this->hostOf($agency);
        $request = fn (string $referer) => Request::create("http://{$host}/api/v1/auth/me", server: ['HTTP_HOST' => $host, 'HTTP_REFERER' => $referer]);

        $this->assertTrue(EnsureFrontendRequestsAreStateful::fromFrontend($request("http://{$host}/admin")));
        $this->assertFalse(EnsureFrontendRequestsAreStateful::fromFrontend($request('http://attacker.example/admin')));
        $this->assertFalse(EnsureFrontendRequestsAreStateful::fromFrontend($request("http://{$host}.attacker.example/")));
    }

    public function test_spa_login_on_an_agency_host_issues_a_session_cookie(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $host = $this->hostOf($agency);

        $this->withHeaders(['Referer' => "http://{$host}/login"])
            ->postJson($this->onAgency($agency, 'auth/login'), ['email' => 'owner@alpha-travel.test', 'password' => self::PASSWORD, 'portal' => 'staff'])
            ->assertOk()
            ->assertCookie(config('session.cookie'));
    }

    public function test_login_rejects_bad_credentials_without_revealing_which_part_is_wrong(): void
    {
        $this->createAgency('alpha-travel');

        $wrongPassword = $this->postJson('/api/v1/auth/login', ['email' => 'owner@alpha-travel.test', 'password' => 'nope-nope-1', 'portal' => 'staff'])->assertUnprocessable();
        $unknownUser = $this->postJson('/api/v1/auth/login', ['email' => 'ghost@nowhere.test', 'password' => 'nope-nope-1', 'portal' => 'staff'])->assertUnprocessable();
        $this->assertSame($wrongPassword->json('errors'), $unknownUser->json('errors'));
        $this->assertGuest('web');
    }

    public function test_suspended_users_cannot_log_in(): void
    {
        $this->createAgency('alpha-travel');
        User::query()->where('email', 'owner@alpha-travel.test')->update(['status' => 'suspended']);

        $this->postJson('/api/v1/auth/login', ['email' => 'owner@alpha-travel.test', 'password' => self::PASSWORD, 'portal' => 'staff'])
            ->assertForbidden()->assertJsonPath('code', 'account_suspended');
    }

    public function test_customer_login_is_only_possible_on_an_agency_website(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => self::PASSWORD, 'portal' => 'customer'])
            ->assertNotFound()->assertJsonPath('code', 'tenant_required');
    }

    public function test_customer_registration_creates_account_and_crm_record(): void
    {
        $agency = $this->createAgency('alpha-travel');

        $this->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'Amina@Example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated()->assertJsonPath('data.user.type', 'customer')->assertJsonPath('data.customer_agency.uuid', $agency->uuid)
            ->assertJsonPath('data.locale', 'en');

        $user = User::query()->where('email', 'amina@example.com')->firstOrFail();
        $this->assertSame($agency->id, $user->agency_id);
        $this->actingAs($user)->getJson($this->onAgency($agency, 'customer/profile'))
            ->assertOk()->assertJsonPath('data.email', 'amina@example.com')->assertJsonPath('data.source', 'website');
    }

    public function test_duplicate_customer_email_in_the_same_agency_is_rejected(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $payload = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'dup@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->postJson($this->onAgency($agency, 'auth/register'), $payload)->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->postJson($this->onAgency($agency, 'auth/register'), $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_weak_passwords_are_rejected(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $this->postJson($this->onAgency($agency, 'auth/register'), ['first_name' => 'A', 'last_name' => 'B', 'email' => 'w@example.com', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_password_reset_flow_uses_the_agencys_registered_domain(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);

        // Host header points at the agency subdomain; the link must come from DB state, not the header.
        $this->postJson($this->onAgency($agency, 'auth/forgot-password'), ['email' => 'owner@alpha-travel.test', 'portal' => 'staff'])->assertOk();

        $url = null;
        Notification::assertSentTo($owner, ResetPassword::class, function (ResetPassword $n) use (&$url) {
            $url = $n->url;

            return true;
        });
        $this->assertStringStartsWith('https://alpha-travel.travel.test/reset-password?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        $this->postJson('/api/v1/auth/reset-password', ['uid' => $q['uid'], 'token' => str_repeat('x', 64), 'password' => 'New-Passw0rd-123', 'password_confirmation' => 'New-Passw0rd-123'])
            ->assertUnprocessable();
        $this->postJson('/api/v1/auth/reset-password', ['uid' => $q['uid'], 'token' => $q['token'], 'password' => 'New-Passw0rd-123', 'password_confirmation' => 'New-Passw0rd-123'])
            ->assertOk();
        // Single use
        $this->postJson('/api/v1/auth/reset-password', ['uid' => $q['uid'], 'token' => $q['token'], 'password' => 'Other-Passw0rd-1', 'password_confirmation' => 'Other-Passw0rd-1'])
            ->assertUnprocessable();

        $this->postJson('/api/v1/auth/login', ['email' => 'owner@alpha-travel.test', 'password' => 'New-Passw0rd-123', 'portal' => 'staff'])->assertOk();
    }

    public function test_forgot_password_does_not_reveal_whether_an_account_exists(): void
    {
        $this->createAgency('alpha-travel');
        $a = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'owner@alpha-travel.test', 'portal' => 'staff'])->assertOk()->json('message');
        $b = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@nowhere.test', 'portal' => 'staff'])->assertOk()->json('message');
        $this->assertSame($a, $b);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->createAgency('alpha-travel');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'owner@alpha-travel.test', 'password' => 'wrong-pass-1', 'portal' => 'staff'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'owner@alpha-travel.test', 'password' => self::PASSWORD, 'portal' => 'staff'])->assertStatus(429);
    }

    public function test_logout_ends_the_session(): void
    {
        $this->createAgency('alpha-travel');
        $this->postJson('/api/v1/auth/login', ['email' => 'owner@alpha-travel.test', 'password' => self::PASSWORD, 'portal' => 'staff'])->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_change_password_requires_the_current_password(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $this->actingAs($this->ownerOf($agency))->putJson('/api/v1/auth/password', ['current_password' => 'wrong', 'password' => 'New-Passw0rd-123', 'password_confirmation' => 'New-Passw0rd-123'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->actingAs($this->ownerOf($agency))->putJson('/api/v1/auth/password', ['current_password' => self::PASSWORD, 'password' => 'New-Passw0rd-123', 'password_confirmation' => 'New-Passw0rd-123'])
            ->assertOk();
    }
}
