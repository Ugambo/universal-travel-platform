<?php

namespace Tests\Feature\Operations;

use App\Modules\Operations\Services\ErrorScrubber;
use App\Modules\Operations\Services\ErrorTracker;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\SentrySdk;
use Sentry\Stacktrace;
use Sentry\UserDataBag;
use Tests\TestCase;

class ErrorTrackingTest extends TestCase
{
    private const SPA = ['Referer' => 'http://localhost/'];

    /** @var list<Event> */
    private array $sent = [];

    /** Binds a real Sentry client whose transport is replaced by a list, with the app's own scrubber. */
    private function captureSentry(): void
    {
        config(['sentry.dsn' => 'https://public@sentry.invalid/1']);
        $client = ClientBuilder::create([
            'dsn' => 'https://public@sentry.invalid/1',
            'default_integrations' => false,
            'send_default_pii' => false,
            'before_send' => function (Event $event) {
                $this->sent[] = ErrorScrubber::beforeSend($event);

                return null; // nothing leaves the test
            },
        ])->getClient();
        SentrySdk::getCurrentHub()->bindClient($client);
    }

    public function test_browser_errors_are_validated_scrubbed_and_logged(): void
    {
        $this->postJson('/api/v1/client-errors', ['kind' => 'nope'], self::SPA)
            ->assertStatus(422)->assertJsonValidationErrors(['message', 'kind']);

        Log::spy();
        $this->postJson('/api/v1/client-errors', [
            'kind' => 'error',
            'message' => "TypeError: cannot read 'x' for ada@example.test",
            'url' => 'http://localhost/reset-password?token=secret-token&email=ada@example.test',
            'stack' => "at render (app.js:1:2)\nat card 4111 1111 1111 1111",
            'release' => 'abc123',
        ], self::SPA)->assertStatus(202)->assertJsonPath('data.received', true);

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) {
            $all = $message.json_encode($context);

            return $message === "Browser error: TypeError: cannot read 'x' for [email]"
                && $context['url'] === 'http://localhost/reset-password'
                && $context['browser_error'] === true
                && ! str_contains($all, 'secret-token')
                && ! str_contains($all, 'ada@example.test')
                && ! str_contains($all, '4111');
        })->once();
    }

    public function test_browser_error_reports_are_rate_limited(): void
    {
        Log::spy();
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/client-errors', ['kind' => 'error', 'message' => 'boom'], self::SPA)->assertStatus(202);
        }
        $this->postJson('/api/v1/client-errors', ['kind' => 'error', 'message' => 'boom'], self::SPA)->assertStatus(429);
    }

    public function test_nothing_is_sent_to_sentry_without_a_dsn(): void
    {
        config(['sentry.dsn' => null]);
        $this->assertFalse(app(ErrorTracker::class)->enabled());
    }

    public function test_browser_errors_are_forwarded_to_sentry_when_configured(): void
    {
        $this->captureSentry();
        Log::spy();

        $this->postJson('/api/v1/client-errors', ['kind' => 'render', 'message' => 'Boom for ada@example.test', 'release' => 'abc123'], self::SPA)
            ->assertStatus(202);

        $this->assertCount(1, $this->sent);
        $event = $this->sent[0];
        $this->assertSame('Browser: Boom for [email]', $event->getMessage());
        $this->assertSame('browser', $event->getTags()['source']);
        $this->assertSame('render', $event->getTags()['kind']);
        $this->assertArrayHasKey('request_id', $event->getTags());
    }

    public function test_server_exceptions_reach_sentry_without_personal_data(): void
    {
        $this->captureSentry();
        Route::get('/api/v1/test-crash', function () {
            throw new RuntimeException("SQLSTATE[23000]: Duplicate entry (Connection: mysql, SQL: insert into users (email) values ('ada@example.test'))");
        });

        $this->getJson('/api/v1/test-crash')->assertStatus(500);

        $this->assertCount(1, $this->sent);
        $value = $this->sent[0]->getExceptions()[0]->getValue();
        $this->assertSame('SQLSTATE[23000]: Duplicate entry (SQL removed)', $value);
    }

    public function test_the_scrubber_strips_requests_users_frames_and_extra_data(): void
    {
        $event = Event::createEvent();
        $event->setRequest([
            'method' => 'POST',
            'url' => 'https://alpha.test/api/v1/auth/login?redirect=x',
            'data' => ['email' => 'ada@example.test', 'password' => 'hunter2-long'],
            'cookies' => ['laravel_session' => 'abc'],
            'query_string' => 'redirect=x',
            'headers' => ['Authorization' => 'Bearer abc', 'Cookie' => 'x=1', 'X-XSRF-TOKEN' => 't', 'User-Agent' => 'Firefox', 'X-Request-Id' => 'req-12345678'],
        ]);
        $event->setUser(UserDataBag::createFromArray(['id' => 5, 'email' => 'ada@example.test', 'ip_address' => '10.0.0.1', 'username' => 'ada']));
        $event->setExceptions([new ExceptionDataBag(
            new RuntimeException('Mail to ada@example.test failed: Bearer sk_live_abcdef'),
            new Stacktrace([new Frame('login', 'app/Auth.php', 10, null, null, ['password' => 'hunter2-long'])]),
        )]);
        $event->setExtra(['password' => 'hunter2-long', 'note' => 'call +234 803 123 4567', 'nested' => ['api_key' => 'x', 'ok' => 'fine']]);

        $out = ErrorScrubber::beforeSend($event);

        $this->assertSame([
            'method' => 'POST',
            'url' => 'https://alpha.test/api/v1/auth/login',
            'headers' => ['user-agent' => 'Firefox', 'x-request-id' => 'req-12345678'],
        ], $out->getRequest());
        $this->assertSame(5, $out->getUser()?->getId());
        $this->assertNull($out->getUser()->getEmail());
        $this->assertNull($out->getUser()->getIpAddress());
        $this->assertNull($out->getUser()->getUsername());
        $this->assertSame('Mail to [email] failed: [credential]', $out->getExceptions()[0]->getValue());
        $this->assertSame([], $out->getExceptions()[0]->getStacktrace()?->getFrames()[0]->getVars());
        $this->assertSame(['password' => '[removed]', 'note' => 'call +[number]', 'nested' => ['api_key' => '[removed]', 'ok' => 'fine']], $out->getExtra());
    }
}
