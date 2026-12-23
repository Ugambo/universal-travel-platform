<?php

namespace App\Modules\Operations\Services;

use App\Modules\Operations\Models\SystemHeartbeat;
use App\Modules\Operations\Support\ScheduledTasks;
use App\Modules\Platform\Services\InstallationService;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

/**
 * The deployment's health as one report: database, migrations, cache,
 * Redis (when used), storage, queue, scheduler and each scheduled task, backups and
 * production configuration. Every figure is measured when asked.
 *
 * Each check is "ok", "warning" (needs attention) or "critical" (something
 * users depend on is not working, or data is at risk). The report contains no
 * secrets, host names or personal data.
 */
class SystemStatus
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    private const RANK = [self::OK => 0, self::WARNING => 1, self::CRITICAL => 2];

    public function __construct(
        private readonly Heartbeats $heartbeats,
        private readonly BackupService $backups,
        private readonly InstallationService $installation,
    ) {}

    /** @return array{status: string, checked_at: string, environment: string, application: array, checks: list<array>} */
    public function report(): array
    {
        $checks = [];
        foreach (['database', 'migrations', 'cache', 'redis', 'storage', 'queue', 'scheduler', 'scheduledTasks', 'backups', 'configuration'] as $check) {
            try {
                array_push($checks, ...$this->{$check}());
            } catch (Throwable $e) {
                $checks[] = $this->check($check, Str::headline($check), self::CRITICAL, 'The check itself failed: '.Str::limit($e->getMessage(), 200));
            }
        }

        $worst = array_reduce($checks, fn (string $carry, array $c) => self::RANK[$c['status']] > self::RANK[$carry] ? $c['status'] : $carry, self::OK);

        return [
            'status' => $worst,
            'checked_at' => now()->toIso8601String(),
            'environment' => (string) config('app.env'),
            'application' => [
                'version' => (string) (config('app.version') ?: 'unknown'),
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'tenancy_mode' => (string) config('tenancy.mode'),
            ],
            'checks' => $checks,
        ];
    }

    private function check(string $key, string $label, string $status, string $message, array $details = []): array
    {
        return ['key' => $key, 'label' => $label, 'status' => $status, 'message' => $message, 'details' => (object) $details];
    }

    private function database(): array
    {
        $start = microtime(true);
        try {
            DB::select('select 1');
        } catch (Throwable) {
            return [$this->check('database', 'Database', self::CRITICAL, 'The database is not reachable.')];
        }
        $ms = (int) round((microtime(true) - $start) * 1000);

        return [$this->check('database', 'Database', $ms > 500 ? self::WARNING : self::OK, $ms > 500 ? "Slow response ({$ms} ms)." : "Connected ({$ms} ms).", [
            'driver' => DB::connection()->getDriverName(),
            'server_version' => (string) DB::selectOne('select version() as v')->v,
            'latency_ms' => $ms,
        ])];
    }

    private function migrations(): array
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));
        $ran = $migrator->getRepository()->getRan();
        $pending = array_values(array_diff($files, $ran));

        return [$pending === []
            ? $this->check('migrations', 'Database migrations', self::OK, 'All '.count($files).' migrations have run.')
            : $this->check('migrations', 'Database migrations', self::CRITICAL, count($pending).' migration(s) have not run: run php artisan migrate --force.', ['pending' => $pending])];
    }

    private function cache(): array
    {
        $key = 'system-status:'.Str::random(12);
        Cache::put($key, 'ok', 30);
        $ok = Cache::get($key) === 'ok';
        Cache::forget($key);

        return [$this->check('cache', 'Cache', $ok ? self::OK : self::CRITICAL, $ok ? 'Read and write work ('.config('cache.default').').' : 'The cache store does not keep values.', ['store' => config('cache.default')])];
    }

    /**
     * Each Redis connection the cache, sessions or queue use: reachable, memory, and settings
     * that would lose sessions or queued jobs. Nothing is reported when Redis is not used.
     */
    private function redis(): array
    {
        $uses = $this->redisUses();
        if ($uses === []) {
            return [];
        }

        $byConnection = [];
        foreach ($uses as $purpose => $connection) {
            $byConnection[$connection][] = $purpose;
        }

        $checks = [];
        $problems = [];
        $status = self::OK;
        $connections = [];
        foreach ($byConnection as $connection => $purposes) {
            $start = microtime(true);
            try {
                $redis = Redis::connection($connection);
                $redis->ping();
                $info = $redis->info('memory');
            } catch (Throwable) {
                $checks[] = $this->check('redis', 'Redis', self::CRITICAL, 'Redis is not reachable (used for '.implode(', ', $purposes).').', ['connection' => $connection]);

                continue;
            }
            $info = is_array($info['Memory'] ?? null) ? $info['Memory'] : (array) $info;
            $policy = (string) ($info['maxmemory_policy'] ?? 'unknown');
            $used = (int) ($info['used_memory'] ?? 0);
            $max = (int) ($info['maxmemory'] ?? 0);
            $usedPercent = $max > 0 ? round($used / $max * 100, 1) : null;

            $keeps = array_values(array_intersect($purposes, ['sessions', 'queue']));
            if ($keeps !== [] && str_starts_with($policy, 'allkeys-')) {
                $status = self::WARNING;
                $problems[] = "maxmemory-policy {$policy} can delete ".implode(' and ', $keeps).' when memory is full: use volatile-lru or noeviction.';
            }
            if ($usedPercent !== null && $usedPercent >= 90) {
                $status = self::WARNING;
                $problems[] = "Memory {$usedPercent}% full: raise maxmemory.";
            }
            $connections[$connection] = array_filter([
                'used_for' => $purposes,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'used_memory' => $info['used_memory_human'] ?? null,
                'maxmemory_policy' => $policy,
                'memory_used_percent' => $usedPercent,
            ], fn ($v) => $v !== null);
        }

        // `php artisan cache:clear` empties the cache's whole Redis database.
        $cacheConnection = $uses['cache'] ?? null;
        foreach (['sessions', 'queue'] as $purpose) {
            if ($cacheConnection !== null && isset($uses[$purpose]) && $this->sameRedisDatabase($cacheConnection, $uses[$purpose])) {
                $status = self::WARNING;
                $problems[] = "The cache and {$purpose} share one Redis database, so clearing the cache also deletes {$purpose}: give the cache its own (REDIS_CACHE_DB).";
            }
        }

        if ($connections !== []) {
            $checks[] = $this->check('redis', 'Redis', $status,
                $problems === [] ? 'Connected (used for '.implode(', ', array_keys($uses)).').' : implode(' ', array_unique($problems)),
                ['connections' => $connections]);
        }

        return $checks;
    }

    /** @return array<string, string> purpose (cache, sessions, queue) => Redis connection name */
    private function redisUses(): array
    {
        $uses = [];
        $store = (string) config('cache.default');
        if (config("cache.stores.{$store}.driver") === 'redis') {
            $uses['cache'] = (string) (config("cache.stores.{$store}.connection") ?: 'default');
        }
        if (config('session.driver') === 'redis') {
            $uses['sessions'] = (string) (config('session.connection') ?: 'default');
        }
        $queue = (string) config('queue.default');
        if (config("queue.connections.{$queue}.driver") === 'redis') {
            $uses['queue'] = (string) (config("queue.connections.{$queue}.connection") ?: 'default');
        }

        return $uses;
    }

    private function sameRedisDatabase(string $a, string $b): bool
    {
        $describe = fn (string $name) => [
            config("database.redis.{$name}.url"), config("database.redis.{$name}.host"),
            (string) config("database.redis.{$name}.port"), (string) config("database.redis.{$name}.database"),
        ];

        return $describe($a) === $describe($b);
    }

    private function storage(): array
    {
        $checks = [];
        foreach (['media' => config('platform.media_disk'), 'documents' => config('platform.uploads.document_disk')] as $purpose => $disk) {
            $config = config("filesystems.disks.{$disk}", []);
            $label = $purpose === 'media' ? 'Media storage' : 'Private document storage';
            if (($config['driver'] ?? null) !== 'local') {
                $checks[] = $this->check("storage_{$purpose}", $label, self::OK, "Disk {$disk} ({$config['driver']}); not checked from here.", ['disk' => $disk]);

                continue;
            }
            $root = $config['root'];
            $writable = is_dir($root) && is_writable($root);
            $free = $writable ? @disk_free_space($root) : false;
            $total = $writable ? @disk_total_space($root) : false;
            $freePercent = ($free !== false && $total) ? round($free / $total * 100, 1) : null;
            $status = ! $writable ? self::CRITICAL : ($freePercent !== null && $freePercent < (float) config('platform.monitoring.min_free_disk_percent') ? self::WARNING : self::OK);
            $message = ! $writable ? "Disk {$disk} is not writable." : ($freePercent !== null ? "Writable; {$freePercent}% free".($status === self::WARNING ? ': running out of space.' : '.') : 'Writable.');
            $checks[] = $this->check("storage_{$purpose}", $label, $status, $message, array_filter(['disk' => $disk, 'free_percent' => $freePercent], fn ($v) => $v !== null));
        }

        return $checks;
    }

    private function queue(): array
    {
        $connection = (string) config('queue.default');
        $driver = config("queue.connections.{$connection}.driver");
        $details = ['connection' => $connection];
        $checks = [];

        if ($driver === 'sync') {
            $checks[] = $this->check('queue', 'Queue', app()->isProduction() ? self::WARNING : self::OK, 'Jobs run during the request (sync): e-mails slow down responses. Use the database (or Redis) queue with a worker in production.', $details);
        } else {
            $details['pending'] = Queue::connection($connection)->size();
            $status = self::OK;
            $message = $details['pending'].' job(s) waiting.';

            if (in_array($driver, ['database', 'redis'], true)) {
                $oldest = $driver === 'database'
                    ? DB::table(config("queue.connections.{$connection}.table", 'jobs'))->whereNull('reserved_at')->min('available_at')
                    // Ready jobs only: delayed jobs wait in a separate list.
                    : Queue::connection($connection)->creationTimeOfOldestPendingJob();
                $wait = $oldest ? max(0, now()->getTimestamp() - (int) $oldest) : 0;
                $details['oldest_wait_seconds'] = $wait;
                $limit = (int) config('platform.monitoring.queue_max_wait_minutes') * 60;
                if ($wait > $limit) {
                    $status = self::CRITICAL;
                    $message = 'The oldest job has waited '.Carbon::now()->subSeconds($wait)->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE).': the queue worker is not running or cannot keep up.';
                }
            }
            $checks[] = $this->check('queue', 'Queue', $status, $message, $details);
        }

        $failedTable = config('queue.failed.table', 'failed_jobs');
        $failedDay = (int) DB::table($failedTable)->where('failed_at', '>=', now()->subDay())->count();
        $failedTotal = (int) DB::table($failedTable)->count();
        $checks[] = $this->check('failed_jobs', 'Failed jobs', $failedDay > 0 ? self::WARNING : self::OK,
            $failedDay > 0 ? "{$failedDay} job(s) failed in the last 24 hours (php artisan queue:failed)." : ($failedTotal > 0 ? "None in the last 24 hours ({$failedTotal} older)." : 'None.'),
            ['last_24_hours' => $failedDay, 'total' => $failedTotal]);

        return $checks;
    }

    private function scheduler(): array
    {
        $beat = $this->heartbeats->get(Heartbeats::SCHEDULER);
        $limit = (int) config('platform.monitoring.scheduler_max_silence_minutes');

        if ($beat?->last_succeeded_at === null) {
            return [$this->check('scheduler', 'Scheduler', self::CRITICAL, 'The scheduler has never run: run php artisan schedule:work (Docker: the scheduler service) or schedule:run from cron every minute.')];
        }
        $age = $beat->last_succeeded_at->diffInSeconds(now());
        $late = $age > $limit * 60;

        return [$this->check('scheduler', 'Scheduler', $late ? self::CRITICAL : self::OK,
            $late ? 'No heartbeat since '.$beat->last_succeeded_at->diffForHumans().': the scheduler has stopped.' : 'Last heartbeat '.$beat->last_succeeded_at->diffForHumans().'.',
            ['last_heartbeat_at' => $beat->last_succeeded_at->toIso8601String()])];
    }

    /** The outcome of each scheduled task (see ScheduledTasks). */
    private function scheduledTasks(): array
    {
        $tasks = ScheduledTasks::all();
        $beats = SystemHeartbeat::query()->whereIn('name', array_map(fn ($n) => ScheduledTasks::PREFIX.$n, array_keys($tasks)))->get()->keyBy('name');
        $rows = [];
        $problems = [];

        foreach ($tasks as $name => $task) {
            $beat = $beats->get(ScheduledTasks::PREFIX.$name);
            // A run was due more than 10 minutes ago but has not started since: it was missed.
            $missed = $beat?->last_started_at !== null
                && $beat->last_started_at->lessThan(Carbon::instance(ScheduledTasks::previousDue($task['cron']))->subMinutes(10));
            $state = match (true) {
                $beat?->last_started_at === null => 'not run yet',
                $beat->isFailing() => 'failed',
                $missed => 'missed',
                default => 'ok',
            };
            if (in_array($state, ['failed', 'missed'], true)) {
                $problems[] = "{$name} ({$state})";
            }
            $rows[] = array_filter([
                'task' => $name,
                'schedule' => $task['cron'],
                'state' => $state,
                'last_started_at' => $beat?->last_started_at?->toIso8601String(),
                'last_succeeded_at' => $beat?->last_succeeded_at?->toIso8601String(),
                'last_failed_at' => $beat?->last_failed_at?->toIso8601String(),
                'last_error' => $state === 'failed' ? $beat->last_error : null,
            ], fn ($v) => $v !== null);
        }

        return [$this->check('scheduled_tasks', 'Scheduled tasks', $problems === [] ? self::OK : self::WARNING,
            $problems === [] ? count($tasks).' tasks; none failing.' : 'Needs attention: '.implode(', ', $problems).'.', ['tasks' => $rows])];
    }

    private function backups(): array
    {
        $problems = $this->backups->configurationProblems();
        $beat = $this->heartbeats->get(Heartbeats::BACKUP);
        $details = array_filter([
            'last_succeeded_at' => $beat?->last_succeeded_at?->toIso8601String(),
            'last_failed_at' => $beat?->last_failed_at?->toIso8601String(),
            'last_backup' => $beat?->details,
            'offsite_disk' => config('backup.offsite_disk'),
        ], fn ($v) => $v !== null);

        if ($problems !== []) {
            return [$this->check('backups', 'Backups', app()->isProduction() ? self::CRITICAL : self::WARNING, 'Automatic backups are not configured: '.implode(' ', $problems), $details)];
        }
        if ($beat !== null && $beat->isFailing()) {
            return [$this->check('backups', 'Backups', self::CRITICAL, 'The last backup failed: '.$beat->last_error, $details)];
        }
        if ($beat?->last_succeeded_at === null) {
            return [$this->check('backups', 'Backups', self::WARNING, 'Configured; no backup has completed yet (daily at '.config('backup.time').', or run php artisan backup:run).', $details)];
        }
        $maxAge = (int) config('backup.max_age_hours');
        $overdue = $beat->last_succeeded_at->lessThan(now()->subHours($maxAge));

        return [$this->check('backups', 'Backups', $overdue ? self::CRITICAL : self::OK,
            ($overdue ? 'Overdue: the last backup completed ' : 'Last backup completed ').$beat->last_succeeded_at->diffForHumans().(config('backup.offsite_disk') ? ' (with off-site copy).' : ' (no off-site copy configured).'),
            $details)];
    }

    /** Settings that are wrong or unsafe in production. */
    private function configuration(): array
    {
        $production = app()->isProduction();
        $issues = [];
        $severity = self::OK;
        $flag = function (bool $condition, string $level, string $message) use (&$issues, &$severity) {
            if ($condition) {
                $issues[] = $message;
                if (self::RANK[$level] > self::RANK[$severity]) {
                    $severity = $level;
                }
            }
        };

        $flag(empty(config('app.key')), self::CRITICAL, 'APP_KEY is not set.');
        $flag($production && config('app.debug'), self::CRITICAL, 'APP_DEBUG is on: error pages would show internals.');
        $flag($production && config('tenancy.trust_tenant_header'), self::CRITICAL, 'TENANCY_TRUST_TENANT_HEADER is on: it is for development only.');
        $flag($production && in_array(config('mail.default'), ['log', 'array'], true), self::WARNING, 'E-mail is not delivered (MAIL_MAILER='.config('mail.default').').');
        $flag($production && ! config('session.secure'), self::WARNING, 'SESSION_SECURE_COOKIE is off: session cookies could travel over plain HTTP.');
        $flag($production && ! str_starts_with((string) config('app.url'), 'https://'), self::WARNING, 'APP_URL does not use https://.');
        $flag($production && $this->logLevel() === 'debug', self::WARNING, 'LOG_LEVEL is debug: logs may hold more personal data than needed.');
        $flag(strlen((string) config('platform.setup_token')) >= 32 && $this->installation->isInstalled(), self::WARNING, 'SETUP_TOKEN is still set after installation: clear it.');

        return [$this->check('configuration', 'Configuration', $severity, $issues === [] ? ($production ? 'Production settings look right.' : 'No problems for a '.config('app.env').' environment.') : implode(' ', $issues))];
    }

    private function logLevel(): ?string
    {
        $channel = config('logging.channels.'.config('logging.default'), []);
        if (($channel['driver'] ?? null) === 'stack') {
            $channel = config('logging.channels.'.($channel['channels'][0] ?? ''), []);
        }

        return $channel['level'] ?? null;
    }
}
