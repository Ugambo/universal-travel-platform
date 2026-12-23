<?php

namespace Tests\Feature\Mail;

use App\Models\User;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Bookings\Services\BookingNotifier;
use App\Modules\Identity\Notifications\ResetPassword;
use App\Modules\Identity\Notifications\VerifyCustomerEmail;
use App\Modules\Platform\Notifications\PlatformMessage;
use App\Modules\Platform\Support\PlatformSettings;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** E-mails sent for an agency carry the agency's name; the sending address stays the platform's. */
class MailBrandingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.name' => 'Platform Codename', 'mail.from.address' => 'no-reply@platform.test', 'mail.from.name' => 'Platform Codename']);
    }

    private static function assertAgencyBranded(MailMessage $mail, string $agencyName): string
    {
        self::assertSame([['no-reply@platform.test', $agencyName]], $mail->from === [] ? [] : [$mail->from]);
        $html = (string) $mail->render();
        self::assertStringContainsString($agencyName, $html);
        self::assertStringNotContainsString('Platform Codename', $html);
        self::assertStringNotContainsString(PlatformSettings::name(), $html);

        return $html;
    }

    public function test_customer_account_e_mails_carry_the_agency_name(): void
    {
        Notification::fake();
        $agency = $this->createAgency('alpha-tours');
        $this->postJson($this->onAgency($agency, 'auth/register'), [
            'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'amina@example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $user = User::query()->where('agency_id', $agency->id)->where('email', 'amina@example.com')->firstOrFail();

        Notification::assertSentTo($user, VerifyCustomerEmail::class, function (VerifyCustomerEmail $n) use ($user) {
            $html = self::assertAgencyBranded($n->toMail($user), 'Alpha Tours');
            self::assertStringContainsString('© '.date('Y').' Alpha Tours', $html);

            return true;
        });

        $this->app['auth']->forgetGuards();
        $this->postJson($this->onAgency($agency, 'auth/forgot-password'), ['email' => 'amina@example.com', 'portal' => 'customer'])->assertOk();
        Notification::assertSentTo($user, ResetPassword::class, fn (ResetPassword $n) => (bool) self::assertAgencyBranded($n->toMail($user), 'Alpha Tours'));
    }

    public function test_booking_e_mails_carry_the_agency_name_and_customers_reply_to_the_agency(): void
    {
        $agency = $this->createAgency('alpha-tours');
        $message = (new BookingMessage('booking.confirmed', 'Booking BK-1: Confirmed', ['Your booking is confirmed.'], 'View booking', 'https://alpha.test/account'))
            ->forAgency($agency, replyToAgency: true);

        $mail = $message->toMail(new AnonymousNotifiable);
        self::assertAgencyBranded($mail, 'Alpha Tours');
        $this->assertSame([['info@alpha-tours.test', null]], $mail->replyTo);

        // Staff e-mails about a visitor keep the visitor as Reply-To.
        $staff = (new BookingMessage('visa.withdrawn', 'Visa VA-1', ['Withdrawn.'], null, null, 'amina@example.com'))->forAgency($agency, replyToAgency: true);
        $this->assertSame([['amina@example.com', null]], $staff->toMail(new AnonymousNotifiable)->replyTo);

        // The brand survives the queue: it is plain strings.
        $restored = unserialize(serialize($message));
        self::assertAgencyBranded($restored->toMail(new AnonymousNotifiable), 'Alpha Tours');

        // The notifier brands what it sends to the agency.
        Notification::fake();
        app(BookingNotifier::class)->toAgency($agency, new BookingMessage('booking.created', 'New request', ['A request.']));
        Notification::assertSentOnDemand(BookingMessage::class, fn (BookingMessage $n) => $n->brand?->name === 'Alpha Tours');
    }

    public function test_platform_e_mails_carry_the_platform_name(): void
    {
        $mail = (new PlatformMessage('announcement', 'Notice', ['Planned maintenance.']))->toMail(new AnonymousNotifiable);
        $this->assertSame(['no-reply@platform.test', PlatformSettings::name()], $mail->from);
        $this->assertStringContainsString(PlatformSettings::name(), (string) $mail->render());
    }
}
