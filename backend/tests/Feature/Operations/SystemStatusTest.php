<?php

namespace Tests\Feature\Operations;

use App\Modules\Operations\Models\SystemHeartbeat;
use App\Modules\Operations\Services\Heartbeats;
use App\Modules\Operations\Services\SystemStatus;
use App\Modules\Operations\Support\ScheduledTasks;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemStatusTest extends TestCase
{
    private const TOKEN = 'monitoring-token-0123456789abcdef0123456789';

    private function check(string $key): array
    {
        return collect(app(SystemStatus::class)->report()['checks'])->firstWhere('key', $key);
    }

    private function healthy(): void
    {
        config(['platform.monitoring.min_free_disk_percent' => 0]); // independent of the test machine's disk
        config(['backup.recipients' => ['age1'.str_repeat('q', 58)]]);
        app(Heartbeats::class)->succeeded(Heartbeats::SCHEDULER);
        app(Heartbeats::class)->succeeded(Heartbeats::BACKUP, ['name' => 'utp-20261221-013000']);
    }

    public function test_a_healthy_deployment_reports_ok(): void
    {
        $this->healthy();

        $report = app(SystemStatus::class)->report();

        $this->assertSame('ok', $report['status'], json_encode($report['checks']));
        $this->assertEqualsCanonicalizing(
            ['database', 'migrations', 'cache', 'storage_media', 'storage_documents', 'queue', 'failed_jobs', 'scheduler', 'scheduled_tasks', 'backups', 'configuration'],
            array_column($report['checks'], 'key'),
        );
    }

    public function test_a_stopped_scheduler_is_critical(): void
    {
        $this->assertSame('critical', $this->check('scheduler')['status']);

        app(Heartbeats::class)->succeeded(Heartbeats::SCHEDULER);
        $this->assertSame('ok', $this->check('scheduler')['status']);

        $this->travel(6)->minutes();
        $this->assertSame('critical', $this->check('scheduler')['status']);
    }

    public function test_low_disk_space_is_reported(): void
    {
        config(['platform.monitoring.min_free_disk_percent' => 100.1]);
        $this->assertSame('warning', $this->check('storage_media')['status']);
        $this->assertStringContainsString('running out of space', $this->check('storage_media')['message']);

        config(['platform.monitoring.min_free_disk_percent' => 0]);
        $this->assertSame('ok', $this->check('storage_media')['status']);
    }

    public function test_a_queue_backlog_and_failed_jobs_are_reported(): void
    {
        config(['queue.default' => 'database']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(2)->getTimestamp(), 'created_at' => now()->subMinutes(2)->getTimestamp()]);
        $this->assertSame('ok', $this->check('queue')['status']);

        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(30)->getTimestamp(), 'created_at' => now()->subMinutes(30)->getTimestamp()]);
        $queue = $this->check('queue');
        $this->assertSame('critical', $queue['status']);
        $this->assertSame(2, $queue['details']->pending);

        DB::table('failed_jobs')->insert(['uuid' => (string) str()->uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        $this->assertSame('warning', $this->check('failed_jobs')['status']);
    }

    public function test_backups_must_be_configured_recent_and_successful_in_production(): void
    {
        config(['backup.recipients' => []]);
        $this->assertSame('warning', $this->check('backups')['status']);
        $this->app['env'] = 'production';
        $this->assertSame('critical', $this->check('backups')['status']);

        config(['backup.recipients' => ['age1'.str_repeat('q', 58)]]);
        $this->assertSame('warning', $this->check('backups')['status']); // configured, none yet

        app(Heartbeats::class)->succeeded(Heartbeats::BACKUP);
        $this->assertSame('ok', $this->check('backups')['status']);

        $this->travel(27)->hours();
        $this->assertStringStartsWith('Overdue', $this->check('backups')['message']);
        $this->assertSame('critical', $this->check('backups')['status']);

        app(Heartbeats::class)->succeeded(Heartbeats::BACKUP);
        app(Heartbeats::class)->failed(Heartbeats::BACKUP, 'Database dump failed: access denied');
        $this->assertSame('critical', $this->check('backups')['status']);
    }

    public function test_unsafe_production_settings_are_flagged(): void
    {
        $this->assertSame('ok', $this->check('configuration')['status']);

        $this->app['env'] = 'production';
        config(['app.debug' => true, 'tenancy.trust_tenant_header' => true, 'mail.default' => 'log', 'session.secure' => false, 'app.url' => 'http://platform.test']);
        $check = $this->check('configuration');

        $this->assertSame('critical', $check['status']);
        foreach (['APP_DEBUG', 'TENANCY_TRUST_TENANT_HEADER', 'MAIL_MAILER', 'SESSION_SECURE_COOKIE', 'APP_URL'] as $setting) {
            $this->assertStringContainsString($setting, $check['message']);
        }
    }

    public function test_scheduled_tasks_record_their_outcome_and_failures_are_reported(): void
    {
        $schedule = new Schedule;
        ScheduledTasks::register($schedule);
        $events = collect($schedule->events());
        $this->assertSame(['scheduler-heartbeat'], $events->pluck('description')->filter(fn ($d) => $d === 'scheduler-heartbeat')->values()->all());

        $reconcile = $events->first(fn ($e) => str_contains($e->command, 'payments:reconcile'));
        $reconcile->callBeforeCallbacks($this->app);
        $reconcile->exitCode = 1;
        $reconcile->callAfterCallbacks($this->app);

        $beat = SystemHeartbeat::query()->find('task:payments:reconcile');
        $this->assertTrue($beat->isFailing());
        $this->assertStringStartsWith('Exit code 1', $beat->last_error);
        $check = $this->check('scheduled_tasks');
        $this->assertSame('warning', $check['status']);
        $this->assertStringContainsString('payments:reconcile (failed)', $check['message']);

        $this->travel(1)->seconds();
        $reconcile->exitCode = 0;
        $reconcile->callAfterCallbacks($this->app);
        $this->assertSame('ok', $this->check('scheduled_tasks')['status']);

        // A run that should have started but did not is reported as missed.
        $this->travel(40)->minutes();
        $this->assertStringContainsString('payments:reconcile (missed)', $this->check('scheduled_tasks')['message']);
    }

    public function test_the_backup_task_is_scheduled_only_once_recipients_are_configured(): void
    {
        $this->assertArrayNotHasKey('backup:run', ScheduledTasks::all());

        config(['backup.recipients' => ['age1'.str_repeat('q', 58)], 'backup.time' => '02:15']);

        $this->assertSame('15 2 * * *', ScheduledTasks::all()['backup:run']['cron']);
    }

    public function test_monitoring_endpoint_needs_the_token_and_answers_on_any_host(): void
    {
        $this->getJson('/api/v1/health/details')->assertNotFound();

        config(['platform.monitoring.token' => self::TOKEN]);
        $this->getJson('http://web/api/v1/health/details')->assertUnauthorized();
        $this->withToken('wrong-token')->getJson('/api/v1/health/details')->assertUnauthorized();

        // The scheduler has never run: critical, so 503 for the uptime monitor.
        $this->withToken(self::TOKEN)->getJson('http://web/api/v1/health/details')
            ->assertStatus(503)->assertJsonPath('status', 'critical')->assertHeader('Cache-Control', 'no-store, private');

        $this->healthy();
        $this->withToken(self::TOKEN)->getJson('http://web/api/v1/health/details')->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_platform_console_status_needs_the_permission(): void
    {
        $agency = $this->createAgency('alpha-travel');
        Sanctum::actingAs($this->ownerOf($agency));
        $this->getJson('/api/v1/admin/system-status')->assertForbidden();

        Sanctum::actingAs($this->platformAdmin('platform_support'));
        $this->getJson('/api/v1/admin/system-status')->assertOk()->assertJsonStructure(['data' => ['status', 'checks' => [['key', 'label', 'status', 'message']]]]);
    }

    public function test_the_report_holds_no_secrets(): void
    {
        $this->healthy();
        config(['platform.monitoring.token' => self::TOKEN]);

        $json = $this->withToken(self::TOKEN)->getJson('/api/v1/health/details')->getContent();

        foreach ([config('app.key'), config('database.connections.mysql.password'), self::TOKEN] as $secret) {
            if ($secret) {
                $this->assertStringNotContainsString($secret, $json);
            }
        }
    }

    public function test_an_unreachable_redis_is_critical(): void
    {
        config([
            'queue.default' => 'redis',
            'database.redis.default.host' => '127.0.0.1',
            'database.redis.default.port' => 1, // nothing listens here
            'database.redis.default.timeout' => 1,
        ]);
        $this->app->forgetInstance('redis');
        Redis::clearResolvedInstances();

        $redis = $this->check('redis');
        $this->assertSame('critical', $redis['status']);
        $this->assertSame('Redis is not reachable (used for queue).', $redis['message']);
        $this->assertSame('critical', app(SystemStatus::class)->report()['status']);
    }
}
