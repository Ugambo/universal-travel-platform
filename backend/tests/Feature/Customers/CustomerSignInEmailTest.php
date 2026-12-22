<?php

namespace Tests\Feature\Customers;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Notifications\SignInEmailChanged;
use App\Modules\Customers\Services\CustomerAccountEmailService;
use App\Modules\Identity\Notifications\VerifyCustomerEmail;
use App\Modules\Identity\Services\EmailVerificationService;
use App\Modules\Identity\Services\PasswordResetService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Staff changing the e-mail of a customer who has an online account. */
class CustomerSignInEmailTest extends TestCase
{
    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = $this->createAgency('alpha-tours');
    }

    /** Registers and verifies a portal customer, returning the login and its linked CRM record. */
    private function portalCustomer(string $email = 'amina@example.com', ?Agency $agency = null): array
    {
        $agency ??= $this->agency;
        $this->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $email,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $this->app['auth']->forgetGuards();
        $user = User::query()->where('agency_id', $agency->id)->where('email', $email)->firstOrFail();
        $this->postJson($this->onAgency($agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($user)])->assertOk();
        $customer = $this->tenant()->runAs($agency, fn () => Customer::query()->where('user_id', $user->id)->firstOrFail());

        return [$user->refresh(), $customer];
    }

    private function staffUpdate(Customer $customer, array $data): TestResponse
    {
        $response = $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->putJson("/api/v1/agency/customers/{$customer->id}", $data);
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $response;
    }

    private function login(string $email): TestResponse
    {
        $response = $this->postJson($this->onAgency($this->agency, 'auth/login'), ['email' => $email, 'password' => self::PASSWORD, 'portal' => 'customer']);
        $this->app['auth']->forgetGuards();

        return $response;
    }

    public function test_a_new_email_on_the_record_becomes_the_sign_in_address_once_confirmed(): void
    {
        [$user, $customer] = $this->portalCustomer();
        $oldToken = app(EmailVerificationService::class)->token($user);
        app(PasswordResetService::class)->createToken($user);
        Notification::fake();

        $this->staffUpdate($customer, ['email' => 'Amina.New@Example.com'])
            ->assertOk()->assertJsonPath('data.email', 'amina.new@example.com')->assertJsonPath('data.has_portal_account', true);

        $user->refresh();
        $this->assertSame('amina.new@example.com', $user->email);
        $this->assertNull($user->email_verified_at, 'the new address must be confirmed');
        $this->assertDatabaseMissing('user_password_resets', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.sign_in_email_changed', 'agency_id' => $this->agency->id]);

        Notification::assertSentTo($user, VerifyCustomerEmail::class);
        Notification::assertSentTo(new AnonymousNotifiable, SignInEmailChanged::class, function ($n, $channels, $notifiable) {
            return $notifiable->routes['mail'] === 'amina@example.com' && $n->maskedNewEmail === 'a***w@example.com' && $n->agencyEmail === 'info@alpha-tours.test';
        });

        // Sign-in follows the record: the old address no longer works.
        $this->login('amina@example.com')->assertUnprocessable();
        $this->login('amina.new@example.com')->assertOk();

        // Bookings stay hidden until the customer confirms the new address; links for the old one are dead.
        $this->actingAs($user)->getJson($this->onAgency($this->agency, 'customer/bookings'))->assertForbidden()->assertJsonPath('code', 'email_verification_required');
        $this->app['auth']->forgetGuards();
        $this->postJson($this->onAgency($this->agency, 'auth/verify-email'), ['token' => $oldToken])->assertUnprocessable();
        $this->postJson($this->onAgency($this->agency, 'auth/verify-email'), ['token' => app(EmailVerificationService::class)->token($user)])->assertOk();
        $this->actingAs($user->refresh())->getJson($this->onAgency($this->agency, 'customer/bookings'))->assertOk();
        $this->actingAs($user)->getJson($this->onAgency($this->agency, 'customer/profile'))->assertOk()->assertJsonPath('data.reference', $customer->reference);
    }

    public function test_the_address_cannot_belong_to_another_customer_account_or_be_removed(): void
    {
        [$user, $customer] = $this->portalCustomer();
        [, $otherRecord] = $this->portalCustomer('musa@example.com');
        // Even with its CRM record deleted, the other customer's login still holds the address.
        $this->tenant()->runAs($this->agency, fn () => $otherRecord->delete());
        Notification::fake();

        $this->staffUpdate($customer, ['email' => 'musa@example.com'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->staffUpdate($customer, ['email' => null])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertSame('amina@example.com', $user->refresh()->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('amina@example.com', $customer->refresh()->email);
        Notification::assertNothingSent();
    }

    public function test_other_agencies_and_staff_logins_do_not_block_the_address(): void
    {
        [$user, $customer] = $this->portalCustomer();
        $this->portalCustomer('shared@example.com', $this->createAgency('beta-trips'));
        $this->staffWithRole($this->agency, 'booking_officer', 'staff@example.com');

        $this->staffUpdate($customer, ['email' => 'shared@example.com'])->assertOk();
        $this->assertSame('shared@example.com', $user->refresh()->email);
        $this->staffUpdate($customer, ['email' => 'staff@example.com'])->assertOk();
        $this->assertSame('staff@example.com', $user->refresh()->email);
    }

    public function test_records_without_an_online_account_and_other_edits_touch_no_login(): void
    {
        [$user, $customer] = $this->portalCustomer();
        $crmOnly = $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson('/api/v1/agency/customers', [
            'first_name' => 'Musa', 'last_name' => 'Ibrahim', 'email' => 'musa@example.com',
        ])->assertCreated()->json('data');
        $this->flushHeaders();
        Notification::fake();

        $this->staffUpdate(Customer::withoutGlobalScopes()->findOrFail($crmOnly['id']), ['email' => 'musa.new@example.com'])->assertOk();
        $this->staffUpdate($customer, ['email' => 'AMINA@example.com', 'phone' => '+234 800 000 0001'])->assertOk()->assertJsonPath('data.phone', '+234 800 000 0001');

        $this->assertSame('amina@example.com', $user->refresh()->email);
        $this->assertNotNull($user->email_verified_at);
        Notification::assertNothingSent();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'customer.sign_in_email_changed']);
    }

    public function test_the_notice_masks_the_new_address(): void
    {
        $this->assertSame('a***w@example.com', CustomerAccountEmailService::mask('amina.new@example.com'));
        $this->assertSame('j***@example.com', CustomerAccountEmailService::mask('jo@example.com'));
        $this->assertStringNotContainsString('amina.new', CustomerAccountEmailService::mask('amina.new@example.com'));
    }
}
