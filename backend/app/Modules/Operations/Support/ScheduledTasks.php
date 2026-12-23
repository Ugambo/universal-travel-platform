<?php

namespace App\Modules\Operations\Support;

use App\Modules\Operations\Services\Heartbeats;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Str;

/**
 * Every scheduled task, in one place: routes/console.php registers them with
 * the scheduler, and the system status report lists them (console routes are
 * not loaded during web requests). Each run records a heartbeat, so a task
 * that fails or stops running shows up in monitoring.
 *
 * Cron expressions are in the application time zone (APP_TIMEZONE).
 */
final class ScheduledTasks
{
    public const PREFIX = 'task:';

    /** @return array<string, array{command: string, cron: string, description: string}> */
    public static function all(): array
    {
        $tasks = [
            'payments:reconcile' => ['command' => 'payments:reconcile', 'cron' => '*/15 * * * *',
                'description' => 'Safety net for missed webhooks: re-verify open payments and refunds with the gateways.'],
            'subscriptions:process' => ['command' => 'subscriptions:process', 'cron' => '7 * * * *',
                'description' => 'Plan changes, ended periods (grace, expiry, automatic renewal) and renewal reminders.'],
            'quotations:expire' => ['command' => 'quotations:expire', 'cron' => '20 0 * * *',
                'description' => 'Sent quotations past their validity date can no longer be accepted.'],
            'support:close-resolved' => ['command' => 'support:close-resolved', 'cron' => '40 2 * * *',
                'description' => 'Support requests resolved two weeks ago without a reply are closed.'],
            'media:prune' => ['command' => 'media:prune', 'cron' => '10 4 * * *',
                'description' => 'Uploaded images that nothing uses any more (older than a day) are deleted.'],
            'queue:prune-failed' => ['command' => 'queue:prune-failed --hours=720', 'cron' => '50 3 * * *',
                'description' => 'Failed jobs older than 30 days are deleted.'],
        ];

        if (config('backup.recipients', []) !== []) {
            [$hour, $minute] = array_map('intval', explode(':', (string) config('backup.time', '01:30')) + [1 => 0]);
            $tasks['backup:run'] = ['command' => 'backup:run', 'cron' => sprintf('%d %d * * *', min(59, max(0, $minute)), min(23, max(0, $hour))),
                'description' => 'Encrypted backup of the database and uploaded files.'];
        }

        return $tasks;
    }

    public static function register(Schedule $schedule): void
    {
        // Proves the scheduler is alive (monitored by the system status report).
        $schedule->call(fn () => app(Heartbeats::class)->succeeded(Heartbeats::SCHEDULER))
            ->everyMinute()->name('scheduler-heartbeat');

        foreach (self::all() as $name => $task) {
            self::monitor($schedule->command($task['command'])->cron($task['cron'])->withoutOverlapping()->description($task['description']), $name);
        }
    }

    /** The most recent time the task should have started (application time zone). */
    public static function previousDue(string $cron): \DateTimeInterface
    {
        return (new CronExpression($cron))->getPreviousRunDate(now(), 0, true, config('app.timezone'));
    }

    private static function monitor(Event $event, string $name): void
    {
        // The command's output of its latest run (overwritten each run) for diagnosing failures.
        $output = storage_path('logs/schedule-'.Str::slug($name).'.log');
        $heartbeat = self::PREFIX.$name;

        $event->sendOutputTo($output)
            ->before(fn () => app(Heartbeats::class)->started($heartbeat))
            ->onSuccess(fn () => app(Heartbeats::class)->succeeded($heartbeat))
            ->onFailure(function () use ($event, $output, $heartbeat) {
                $tail = is_file($output) ? trim(mb_substr((string) file_get_contents($output), -300)) : '';
                app(Heartbeats::class)->failed($heartbeat, 'Exit code '.($event->exitCode ?? '?').($tail !== '' ? ': '.$tail : ''));
            });
    }
}
