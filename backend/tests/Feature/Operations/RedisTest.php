<?php

namespace Tests\Feature\Operations;

use App\Modules\Operations\Services\SystemStatus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;
use Throwable;

/**
 * Cache, sessions and the queue on a real Redis server (docs/deployment.md, "Redis").
 *
 * Uses Redis databases 14 and 15 of the server at REDIS_HOST (default 127.0.0.1) and empties
 * them afterwards. Skipped when no server answers, unless REDIS_TESTS=required (as in CI).
 */
class RedisTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.redis.default.database' => 14,
            'database.redis.cache.database' => 15,
            'database.redis.default.timeout' => 1,
            'database.redis.cache.timeout' => 1,
        ]);
        $this->app->forgetInstance('redis');
        Redis::clearResolvedInstances();

        try {
            Redis::connection('default')->ping();
        } catch (Throwable $e) {
            if (env('REDIS_TESTS') === 'required') {
                $this->fail('Redis is required (REDIS_TESTS=required) but not reachable: '.$e->getMessage());
            }
            $this->markTestSkipped('No Redis server at '.config('database.redis.default.host').': '.$e->getMessage());
        }
        $this->flush();
    }

    protected function tearDown(): void
    {
        if ($this->app !== null && $this->status()->isSuccess()) {
            $this->flush();
        }
        parent::tearDown();
    }

    private function flush(): void
    {
        Redis::connection('default')->flushdb();
        Redis::connection('cache')->flushdb();
    }

    private function useRedis(): void
    {
        config(['cache.default' => 'redis', 'session.driver' => 'redis', 'queue.default' => 'redis']);
    }

    private function redisCheck(): ?array
    {
        return collect(app(SystemStatus::class)->report()['checks'])->firstWhere('key', 'redis');
    }

    public function test_the_cache_locks_and_rate_limits_work_on_redis(): void
    {
        $this->useRedis();

        Cache::put('greeting', 'sannu', 60);
        $this->assertSame('sannu', Cache::get('greeting'));
        $this->assertSame(1, Redis::connection('cache')->dbSize(), 'The cache uses its own Redis database.');

        // The nightly backup takes a lock so two servers never run it at once.
        $lock = Cache::lock('backup:run', 30);
        $this->assertTrue($lock->get());
        $this->assertFalse(Cache::lock('backup:run', 30)->get());
        $lock->release();
        $this->assertTrue(Cache::lock('backup:run', 30)->get());

        for ($i = 0; $i < 3; $i++) {
            RateLimiter::hit('public-forms:test', 60);
        }
        $this->assertTrue(RateLimiter::tooManyAttempts('public-forms:test', 3));
    }

    public function test_sessions_are_kept_in_redis_apart_from_the_cache(): void
    {
        $this->useRedis();

        $session = app('session')->driver('redis');
        $session->start();
        $session->put('portal', 'customer');
        $session->save();

        app('session')->forgetDrivers();
        $fresh = app('session')->driver('redis');
        $fresh->setId($session->getId());
        $fresh->start();
        $this->assertSame('customer', $fresh->get('portal'));

        // Clearing the cache must not sign anyone out.
        Artisan::call('cache:clear');
        app('session')->forgetDrivers();
        $again = app('session')->driver('redis');
        $again->setId($session->getId());
        $again->start();
        $this->assertSame('customer', $again->get('portal'));
    }

    public function test_queued_jobs_wait_in_redis_and_a_worker_runs_them(): void
    {
        $this->useRedis();
        Cache::store('array')->forget('job-ran');

        dispatch(fn () => Cache::store('array')->put('job-ran', true));
        $this->assertSame(1, Queue::connection('redis')->size());

        $queue = collect(app(SystemStatus::class)->report()['checks'])->firstWhere('key', 'queue');
        $this->assertSame('ok', $queue['status']);
        $this->assertSame(1, $queue['details']->pending);
        $this->assertLessThan(60, $queue['details']->oldest_wait_seconds);

        Artisan::call('queue:work', ['connection' => 'redis', '--once' => true, '--stop-when-empty' => true]);

        $this->assertTrue(Cache::store('array')->get('job-ran'));
        $this->assertSame(0, Queue::connection('redis')->size());
    }

    public function test_the_status_report_checks_each_redis_connection(): void
    {
        $this->assertNull($this->redisCheck(), 'No Redis check while Redis is not used.');

        $this->useRedis();
        $check = $this->redisCheck();
        $this->assertSame('ok', $check['status'], $check['message']);
        $this->assertSame(['cache'], $check['details']->connections['cache']['used_for']);
        $this->assertSame(['sessions', 'queue'], $check['details']->connections['default']['used_for']);
        $this->assertArrayNotHasKey('host', $check['details']->connections['default']);

        // The cache in the same database as sessions and jobs: cache:clear would delete them.
        config(['database.redis.cache.database' => 14]);
        Redis::purge('cache');
        $check = $this->redisCheck();
        $this->assertSame('warning', $check['status']);
        $this->assertStringContainsString('share one Redis database', $check['message']);
    }
}
