<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Messaging\Support\PhoneNumber;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class TextMessagesTest extends PaymentsTestCase
{
    // Not a real key: a placeholder of the documented shape.
    private const API_KEY = 'TLtest'.'0000000000000000000000000000000000000000000000000000000000';

    protected function setUp(): void
    {
        parent::setUp();
        // Numbers typed with a leading 0 are read as local to the agency's country.
        $this->agency->forceFill(['country_code' => 'NG'])->save();
    }

    private function connect(string $mode, string $channel = 'sms'): void
    {
        $this->staff()->putJson('/api/v1/agency/integrations/termii', ['mode' => $mode, 'is_enabled' => true,
            'credentials' => ['api_key' => self::API_KEY, 'sender_id' => 'ALPHATOURS', 'channel' => $channel]])->assertOk()->assertJsonPath('data.category', 'messaging');
    }

    private function optIn(User $customer, bool $on = true): void
    {
        $this->as($customer)->putJson($this->onAgency($this->agency, 'customer/profile'), ['phone' => '0803 123 4567', 'text_updates' => $on])->assertOk()
            ->assertJsonPath('data.text_updates', $on);
    }

    private function cancel(string $reference): void
    {
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'cancelled', 'note' => 'Dates no longer available'])->assertOk();
    }

    public function test_sandbox_mode_logs_the_message_and_never_sends_it(): void
    {
        $this->connect('sandbox');
        [$reference, $customer] = $this->acceptedBooking();
        $this->optIn($customer);
        $this->cancel($reference);

        Http::assertNothingSent();
        $row = DB::table('text_messages')->where('event', 'booking.cancelled')->first();
        $this->assertSame(['sandbox', 'sandbox', '2348031234567', 'sms'], [$row->status, $row->mode, $row->to, $row->channel]);
        $this->assertStringStartsWith("Alpha Tours: Booking {$reference}: Cancelled. http", $row->body);
        $this->assertLessThanOrEqual(306, mb_strlen($row->body));

        $this->staff()->getJson('/api/v1/agency/text-messages')->assertOk()
            ->assertJsonPath('data.0.status', 'sandbox')->assertJsonPath('data.0.to', '2348••••••567');
        $this->staff($this->staffWithRole($this->agency, 'booking_officer'))->getJson('/api/v1/agency/text-messages')->assertForbidden();
        $this->staff(agency: $this->createAgency('beta-tours'))->getJson('/api/v1/agency/text-messages')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_nothing_is_texted_without_the_customers_consent(): void
    {
        $this->connect('production');
        [$reference, $customer] = $this->acceptedBooking();
        $this->optIn($customer, false);
        $this->cancel($reference);

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('text_messages')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.updated']);
    }

    public function test_production_sends_once_through_termii_and_records_failures(): void
    {
        $this->connect('production', 'whatsapp');
        [$reference, $customer] = $this->acceptedBooking();
        $this->optIn($customer);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.text_updates_enabled']);

        Http::fake(['https://api.ng.termii.com/api/sms/send' => Http::sequence()
            ->push(['message_id' => '9122821270554876574', 'message' => 'Successfully Sent', 'balance' => 9])
            ->push(['message' => 'Insufficient balance'], 400)]);
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payments", ['amount' => '100', 'method' => 'bank_transfer', 'paid_at' => now()->toDateString()])->assertCreated();
        $this->cancel($reference);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.ng.termii.com/api/sms/send' && $r['to'] === '2348031234567'
            && $r['from'] === 'ALPHATOURS' && $r['channel'] === 'whatsapp' && $r['api_key'] === self::API_KEY && str_contains($r['sms'], $reference));
        $rows = DB::table('text_messages')->orderBy('id')->get();
        $this->assertSame(['sent', 'failed'], $rows->pluck('status')->all());
        $this->assertSame('9122821270554876574', $rows[0]->provider_message_id);
        $this->assertStringContainsString('Insufficient balance', (string) $rows[1]->error);
        // The failure never undid the change that caused it.
        $this->staff()->getJson("/api/v1/agency/bookings/{$reference}")->assertJsonPath('data.status', 'cancelled');
        // The API key is never in the log or the API.
        $this->assertStringNotContainsString(self::API_KEY, $this->staff()->getJson('/api/v1/agency/text-messages')->getContent());
        $this->assertStringNotContainsString(self::API_KEY, $this->staff()->getJson('/api/v1/agency/integrations')->getContent());
    }

    public function test_credentials_are_validated_and_checked_without_sending(): void
    {
        $put = fn (array $credentials) => $this->staff()->putJson('/api/v1/agency/integrations/termii', ['credentials' => $credentials]);
        $put(['api_key' => self::API_KEY, 'sender_id' => 'no spaces!'])->assertUnprocessable()->assertJsonPath('code', 'credential_mode_mismatch');
        $put(['api_key' => self::API_KEY, 'sender_id' => 'ALPHA', 'base_url' => 'https://evil.example.com'])->assertUnprocessable();
        $put(['api_key' => self::API_KEY, 'sender_id' => 'ALPHA', 'channel' => 'pigeon'])->assertUnprocessable();
        $put(['api_key' => self::API_KEY, 'sender_id' => 'ALPHA', 'base_url' => 'https://v3.api.termii.com'])->assertOk()
            ->assertJsonPath('data.fields.2.options.1', ['value' => 'whatsapp', 'label' => 'WhatsApp']);

        Http::fake(['https://v3.api.termii.com/api/get-balance*' => Http::response(['user' => 'Alpha', 'balance' => 120.5, 'currency' => 'NGN'])]);
        $this->staff()->postJson('/api/v1/agency/integrations/termii/check')->assertOk()
            ->assertJsonPath('data.last_check_ok', true)->assertJsonPath('data.last_check_message', 'Connected. Balance: NGN 120.5.');
        Http::assertSentCount(1);
    }

    public function test_phone_numbers_are_normalised_or_skipped(): void
    {
        $this->assertSame('2348031234567', PhoneNumber::international('0803 123 4567', 'NG'));
        $this->assertSame('2348031234567', PhoneNumber::international('+234 (803) 123-4567', 'GH'));
        $this->assertSame('447700900123', PhoneNumber::international('0044 7700 900123', 'NG'));
        $this->assertNull(PhoneNumber::international('0803 123 4567', 'US'));
        $this->assertNull(PhoneNumber::international('12345', 'NG'));
        $this->assertNull(PhoneNumber::international(null, 'NG'));
    }
}
