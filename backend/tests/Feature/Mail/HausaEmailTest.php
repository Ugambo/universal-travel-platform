<?php

namespace Tests\Feature\Mail;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Notifications\VerifyCustomerEmail;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HausaEmailTest extends TestCase
{
    private function offerHausa(bool $on): void
    {
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)
            ->putJson('/api/v1/agency/settings', ['localization' => ['supported_languages' => $on ? ['en', 'ha'] : ['en']]])->assertOk();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    private function packageBooking(string $email, array $extra = []): string
    {
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)
            ->postJson('/api/v1/agency/packages', ['title' => 'Umrah Package', 'price' => '2500', 'duration_days' => 10, 'status' => 'published']);
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->postJson($this->onAgency($this->agency, 'bookings'), [
            'package_slug' => 'umrah-package', 'adults' => 1, 'first_name' => 'Musa', 'last_name' => 'Bello', 'email' => $email, ...$extra,
        ])->assertCreated()->json('data.reference');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = $this->createAgency('hjs-test');
    }

    private Agency $agency;

    public function test_a_customer_who_chose_hausa_gets_hausa_emails_with_a_hausa_layout(): void
    {
        $this->offerHausa(true);
        $this->settingsRejectUnknownLanguages();
        $reference = $this->packageBooking('musa@example.com', ['locale' => 'ha']);

        Notification::assertSentTo(new AnonymousNotifiable, BookingMessage::class, function (BookingMessage $n) use ($reference) {
            if ($n->event !== 'booking.received') {
                return false;
            }
            $this->assertSame('ha', $n->locale);
            $this->assertSame("Mun karɓi buƙatar ajiyarku {$reference}", $n->subject);
            $this->assertStringContainsString('Lambar shaidarku ita ce', $n->lines[0]);

            App::setLocale('ha');
            $html = (string) $n->toMail(new AnonymousNotifiable)->render();
            App::setLocale('en');
            $this->assertStringContainsString('Gaisuwa,', $html);

            return true;
        });
        // The agency's own copy stays in English.
        Notification::assertSentTo(new AnonymousNotifiable, BookingMessage::class, fn (BookingMessage $n) => $n->event === 'booking.requested' && $n->locale === null);
    }

    public function test_hausa_falls_back_to_english_when_the_agency_does_not_offer_it(): void
    {
        $this->offerHausa(true);
        $reference = $this->packageBooking('musa@example.com', ['locale' => 'ha']);
        $this->offerHausa(false);
        Notification::fake();

        $customer = $this->tenant()->runAs($this->agency, fn () => Customer::query()->where('email', 'musa@example.com')->firstOrFail());
        $this->assertSame('ha', $customer->locale, 'the choice is kept');
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'cancelled', 'note' => 'Full'])->assertOk();
        Notification::assertSentTo(new AnonymousNotifiable, BookingMessage::class, fn (BookingMessage $n) => $n->event === 'booking.cancelled' && $n->locale === 'en' && str_ends_with($n->subject, ': Cancelled'));
    }

    public function test_registration_profile_and_account_emails_follow_the_offered_language(): void
    {
        // Not offered: the choice is ignored.
        $this->postJson($this->onAgency($this->agency, 'auth/register'), ['first_name' => 'Ada', 'last_name' => 'Sani', 'email' => 'ada@example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'locale' => 'ha'])->assertCreated();
        Notification::assertSentTo(User::query()->where('email', 'ada@example.com')->first(), VerifyCustomerEmail::class,
            fn ($n, $channels, $user) => $user->preferredLocale() === 'en');

        $this->offerHausa(true);
        $this->postJson($this->onAgency($this->agency, 'auth/register'), ['first_name' => 'Hauwa', 'last_name' => 'Idris', 'email' => 'hauwa@example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'locale' => 'ha'])->assertCreated()
            ->assertJsonPath('data.locale', 'ha'); // the website starts in Hausa on any device
        $hauwa = User::query()->where('email', 'hauwa@example.com')->firstOrFail();
        $this->assertSame('ha', $hauwa->preferredLocale());
        App::setLocale('ha');
        $this->assertSame('Tabbatar da adireshin imel ɗinku na HJS Test', (new VerifyCustomerEmail('https://x.test', 'HJS Test'))->toMail($hauwa)->subject);
        App::setLocale('en');
    }

    private function settingsRejectUnknownLanguages(): void
    {
        $this->asStaffOf($this->ownerOf($this->agency), $this->agency)
            ->putJson('/api/v1/agency/settings', ['localization' => ['supported_languages' => ['en', 'xx']]])->assertUnprocessable();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }
}
